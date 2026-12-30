<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamPaper;
use App\Models\Exams\ExamResult;
use App\Models\Institution;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The re-exam (supplementary) after a final exam, for schools that hold one. */
class ReExamTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private SchoolClass $class;

    private Exam $final;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-02-20 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 5', 'numeric_level' => 5, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 6', 'numeric_level' => 6, 'sections' => ['A']])->assertSessionHasNoErrors();
        foreach (['English' => 'ENG', 'Maths' => 'MATH', 'Science' => 'SCI'] as $n => $c) {
            $this->post($this->url('academics/subjects'), ['name' => $n, 'code' => $c, 'type' => 'theory', 'is_optional' => false])->assertSessionHasNoErrors();
        }
        $session = $this->ac('2026-27');
        $this->class = $this->in(fn () => SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 5')->with('sections')->firstOrFail());
        $this->put($this->url('academics/class-subjects'), ['session_id' => $session, 'class_id' => $this->class->id,
            'rows' => $this->in(fn () => Subject::query()->pluck('id')->map(fn ($id) => ['subject_id' => $id, 'total_marks_default' => 100])->all())])->assertSessionHasNoErrors();
        foreach (['Good', 'One', 'Two', 'Three'] as $i => $name) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session, 'section_id' => $this->class->sections->first()->id,
                'father' => ['name' => "Father {$name}", 'phone' => "0300 111000{$i}"], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->in(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        $this->post($this->url('exams'), ['session_id' => $session, 'name' => 'Annual', 'type' => 'final', 'start_date' => '2027-02-10', 'end_date' => '2027-02-18'])->assertSessionHasNoErrors();
        $this->final = $this->in(fn () => Exam::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->post($this->url("exams/{$this->final->id}/classes"), ['class_ids' => [$this->class->id]])->assertSessionHasNoErrors();
        $this->enter($this->final, 'ENG', ['Good' => 80, 'One' => 70, 'Two' => 20, 'Three' => 10])->assertOk();
        $this->enter($this->final, 'MATH', ['Good' => 75, 'One' => 30, 'Two' => 25, 'Three' => 15])->assertOk();
        $this->enter($this->final, 'SCI', ['Good' => 85, 'One' => 60, 'Two' => 90, 'Three' => 20])->assertOk();
        $this->calculate($this->final);
    }

    public function test_a_school_without_re_exam_sees_no_change(): void
    {
        $this->get($this->url("exams/{$this->final->id}"))->assertInertia(fn (Assert $p) => $p->where('reexam.max', 0)->where('reexam.students', 0)->where('reexam.made', null)->missing('types.reexam'));
        $this->post($this->url("exams/{$this->final->id}/re-exam"), ['name' => 'Again'])->assertSessionHasErrors('reexam');
        $this->promotion()->assertInertia(fn (Assert $p) => $p->where('reexam', null)->where("results.{$this->students['One']}.result", 'fail')->missing("results.{$this->students['One']}.reexam"));
        // It cannot be made as an ordinary exam either.
        $this->post($this->url('exams'), ['session_id' => $this->ac('2026-27'), 'name' => 'X', 'type' => 'reexam'])->assertSessionHasErrors('type');
    }

    public function test_only_the_failed_subjects_are_sat_again_and_the_result_decides(): void
    {
        $this->allow(2);
        $this->get($this->url("exams/{$this->final->id}"))->assertInertia(fn (Assert $p) => $p->where('reexam.max', 2)->where('reexam.students', 2)->where('reexam.can', true));
        // Before there is a re-exam: who may sit it waits, who failed too much does not.
        $this->promotion()->assertInertia(fn (Assert $p) => $p->where('reexam.max', 2)->where('reexam.exam', null)
            ->where("results.{$this->students['One']}.reexam", 'waiting')->where("results.{$this->students['Two']}.reexam", 'waiting')
            ->missing("results.{$this->students['Three']}.reexam")->missing("results.{$this->students['Good']}.reexam"));

        $re = $this->hold();
        $this->assertSame(['ENG', 'MATH'], $this->in(fn () => $re->papers()->with('subject')->get()->pluck('subject.code')->sort()->values()->all()));
        $this->get($this->url("exams/{$re->id}"))->assertInertia(fn (Assert $p) => $p->where('reexam.of.id', $this->final->id)->has('reexam.students', 2)
            ->where('exam.type_label', 'Re-exam')->where('papers', fn ($ps) => collect($ps)->pluck('students', 'subject')->sortKeys()->all() === ['English' => 1, 'Maths' => 2]));
        $this->get($this->url("exams/{$re->id}/papers/{$this->paper($re, 'ENG')->id}/marks"))->assertInertia(fn (Assert $p) => $p->has('students', 1)->where('students.0.name', 'Two'));
        $this->enter($re, 'ENG', ['One' => 90])->assertUnprocessable(); // he passed English
        $this->enter($re, 'MATH', ['Good' => 90])->assertUnprocessable();

        $this->enter($re, 'MATH', ['One' => 55, 'Two' => 61])->assertOk();
        $this->calculate($re);
        $one = $this->resultOf($re, 'One');
        $this->assertSame(['pass', 0, 185.0, 300.0, null], [$one->result, $one->failed_subjects, $one->obtained, $one->total, $one->position_class]);
        $this->assertSame('Re-exam, first 30/100', collect($one->subjects)->firstWhere('subject', 'Maths')['remark']);
        $this->assertSame('incomplete', $this->resultOf($re, 'Two')->result); // English is still to come
        $this->promotion()->assertInertia(fn (Assert $p) => $p->where('filters.exam', $this->final->id)->has('exams', 1)->where('reexam.exam.id', $re->id)
            ->where("results.{$this->students['One']}.result", 'pass')->where("results.{$this->students['One']}.reexam", 'done')
            ->where("results.{$this->students['Two']}.reexam", 'waiting'));

        // Absent in English: the first marks stay, and one failed subject is a fail.
        $this->enter($re, 'ENG', ['Two' => 'A'])->assertOk();
        $this->calculate($re);
        $two = $this->resultOf($re, 'Two');
        $this->assertSame(['fail', 1, 171.0], [$two->result, $two->failed_subjects, $two->obtained]);
        $this->promotion()->assertInertia(fn (Assert $p) => $p->where("results.{$this->students['Two']}.result", 'fail')->where("results.{$this->students['Two']}.reexam", 'done')->where("results.{$this->students['Two']}.failed_subjects", 1));

        // The final result itself is as it was, and both can be printed.
        $this->assertSame('fail', $this->resultOf($this->final, 'One')->result);
        $this->post($this->url("exams/{$re->id}/publish"))->assertSessionHasNoErrors();
        $this->get($this->url("exams/{$re->id}/report-cards?student={$this->students['One']}"))->assertOk()->assertSee('Re-exam, first 30/100')->assertSee('English');
        $this->get($this->url("exams/{$re->id}/results"))->assertInertia(fn (Assert $p) => $p->has('subjects', 2)->has('results', 2));
    }

    public function test_worse_marks_do_not_count(): void
    {
        $this->allow(1);
        $re = $this->hold();
        $this->enter($re, 'MATH', ['One' => 12])->assertOk();
        $this->calculate($re);
        $r = $this->resultOf($re, 'One');
        $this->assertSame(['fail', 160.0, 'Re-exam 12/100'], [$r->result, $r->obtained, collect($r->subjects)->firstWhere('subject', 'Maths')['remark']]);
    }

    public function test_it_follows_a_correction_of_the_final_exam(): void
    {
        $this->allow(2);
        $re = $this->hold();
        $this->enter($re, 'MATH', ['One' => 55, 'Two' => 61])->assertOk();
        $this->calculate($re);

        // One had passed Maths after all, and Three failed only Science once his marks were put right.
        $this->enter($this->final, 'MATH', ['One' => 45, 'Three' => 50])->assertOk();
        $this->enter($this->final, 'ENG', ['Three' => 50])->assertOk();
        $this->calculate($this->final);
        $this->assertNull($this->in(fn () => ExamResult::query()->where('exam_id', $re->id)->where('student_id', $this->students['One'])->first()));
        $this->assertSame('incomplete', $this->resultOf($re, 'Three')->result);
        $this->get($this->url("exams/{$re->id}"))->assertInertia(fn (Assert $p) => $p->where('papers', fn ($ps) => collect($ps)->pluck('students', 'subject')->sortKeys()->all() === ['English' => 1, 'Maths' => 1, 'Science' => 1]));

        // The school's rule of that day stays with this re-exam.
        $this->allow(0);
        $this->calculate($re);
        $this->assertSame(2, $this->in(fn () => ExamResult::query()->where('exam_id', $re->id)->count()));
        $this->promotion()->assertInertia(fn (Assert $p) => $p->where("results.{$this->students['Three']}.reexam", 'waiting'));
    }

    public function test_the_two_exams_hold_together(): void
    {
        $this->allow(2);
        $re = $this->hold();
        $this->post($this->url("exams/{$this->final->id}/re-exam"), ['name' => 'Second'])->assertSessionHasErrors('reexam');
        $this->post($this->url("exams/{$re->id}/re-exam"), ['name' => 'Third'])->assertSessionHasErrors('reexam');
        $this->delete($this->url("exams/{$this->final->id}"))->assertSessionHasErrors('exam');
        $row = ['name' => 'Annual', 'start_date' => '2027-02-10', 'end_date' => '2027-02-18'];
        $this->put($this->url("exams/{$this->final->id}"), $row + ['type' => 'term'])->assertSessionHasErrors('type');
        $this->put($this->url("exams/{$this->final->id}"), $row + ['type' => 'final'])->assertSessionHasNoErrors();
        $this->post($this->url("exams/{$re->id}/classes"), ['class_ids' => [$this->class->id]])->assertSessionHasErrors('paper');
        $this->delete($this->url("exams/{$re->id}/papers/{$this->paper($re, 'ENG')->id}"))->assertSessionHasErrors('paper');
        // Renaming and dates are the school's.
        $this->put($this->url("exams/{$re->id}"), ['name' => 'Supplementary', 'type' => 'reexam', 'start_date' => '2027-03-05', 'end_date' => '2027-03-06'])->assertSessionHasNoErrors();
        // Without it, the final exam is free again.
        $this->delete($this->url("exams/{$re->id}"))->assertSessionHasNoErrors();
        $this->hold('Again');
    }

    /** New classes start on 1 March; the re-exam of the old session is held in them. */
    public function test_it_goes_on_after_the_new_classes_started(): void
    {
        $this->allow(1);
        $re = $this->hold();
        $this->post($this->url('academics/sessions'), ['name' => '2027-28', 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-28'])->assertSessionHasNoErrors();
        $six = $this->in(fn () => SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 6')->with('sections')->firstOrFail());
        $promote = fn (string $name, string $action) => $this->post($this->url('students/promotion'), ['from_session_id' => $this->ac('2026-27'), 'to_session_id' => $this->ac('2027-28'), 'to_class_id' => $six->id,
            'to_section_id' => $six->sections->first()->id, 'repeat_section_id' => $this->class->sections->first()->id, 'date' => '2027-02-28', 'decisions' => [$this->students[$name] => ['action' => $action]]])->assertSessionHasNoErrors();
        $promote('Good', 'promote');
        $promote('Three', 'repeat');
        $this->post($this->url('academics/sessions/'.$this->ac('2027-28').'/current'))->assertSessionHasNoErrors();

        // It is still in the list of exams and the page opens on the old session, with the one who waits.
        $this->get($this->url('exams'))->assertInertia(fn (Assert $p) => $p->where('exams', fn ($e) => collect($e)->pluck('id')->all() === [$re->id]));
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', ['school' => 'al-noor', 'login' => $this->owner->email, 'password' => 'password', 'device_name' => 'Phone'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/teacher/exams')->assertOk()->assertJsonPath('exams.0.id', $re->id)->assertJsonPath('exams.0.papers.0.students', 1);
        $this->actingAs($this->owner);
        $this->enter($re, 'MATH', ['One' => 70])->assertOk();
        $this->calculate($re);
        $this->get($this->url("students/promotion?class={$this->class->id}"))->assertInertia(fn (Assert $p) => $p->where('filters.from', $this->ac('2026-27'))
            ->where("results.{$this->students['One']}.result", 'pass')->has('students', 2));
        $promote('One', 'promote');
        $this->assertSame($six->id, $this->in(fn () => StudentEnrollment::query()->where('student_id', $this->students['One'])->where('session_id', $this->ac('2027-28'))->value('class_id')));

        // Moved up by now: the result stays, and is calculated the same.
        $this->calculate($re);
        $this->assertSame('pass', $this->resultOf($re, 'One')->result);
        $this->post($this->url("exams/{$re->id}/publish"))->assertSessionHasNoErrors();
        $this->get($this->url('exams'))->assertInertia(fn (Assert $p) => $p->has('exams', 0));
    }

    public function test_another_school_cannot_touch_it(): void
    {
        $this->allow(2);
        $re = $this->hold();
        [, $other] = $this->makeInstitution('City School', 'city');
        $this->actingAs($other);
        $this->post("/app/city/exams/{$this->final->id}/re-exam", ['name' => 'X'])->assertNotFound();
        $this->get("/app/city/exams/{$re->id}")->assertNotFound();
    }

    private function hold(string $name = 'Re-exam: Annual'): Exam
    {
        $this->post($this->url("exams/{$this->final->id}/re-exam"), ['name' => $name, 'start_date' => '2027-03-05', 'end_date' => '2027-03-06'])->assertSessionHasNoErrors();

        return $this->in(fn () => Exam::query()->withoutGlobalScope('branch')->where('reexam_of', $this->final->id)->firstOrFail());
    }

    private function allow(int $subjects): void
    {
        $this->put($this->url('settings/grading'), ['pass_percentage' => 40, 'fail_rule' => 'any_subject', 'position_pass_only' => true, 'reexam_max_subjects' => $subjects,
            'scale' => [['grade' => 'A', 'min' => 80], ['grade' => 'B', 'min' => 40], ['grade' => 'F', 'min' => 0]]])->assertSessionHasNoErrors();
    }

    private function calculate(Exam $exam): void
    {
        $this->post($this->url("exams/{$exam->id}/results/calculate"))->assertSessionHasNoErrors();
    }

    private function promotion(): TestResponse
    {
        return $this->get($this->url("students/promotion?class={$this->class->id}"))->assertOk();
    }

    private function resultOf(Exam $exam, string $name): ExamResult
    {
        return $this->in(fn () => ExamResult::query()->where('exam_id', $exam->id)->where('student_id', $this->students[$name])->firstOrFail());
    }

    private function paper(Exam $exam, string $code): ExamPaper
    {
        return $this->in(fn () => ExamPaper::query()->where('exam_id', $exam->id)->where('subject_id', Subject::query()->where('code', $code)->value('id'))->firstOrFail());
    }

    private function enter(Exam $exam, string $code, array $marks): TestResponse
    {
        return $this->postJson($this->url("exams/{$exam->id}/papers/{$this->paper($exam, $code)->id}/marks"), ['entries' => collect($marks)
            ->map(fn ($m, $name) => ['student_id' => $this->students[$name], 'marks' => $m === 'A' ? null : $m, 'is_absent' => $m === 'A'])->values()->all()]);
    }

    private function ac(string $name): int
    {
        return $this->in(fn () => AcademicSession::query()->where('name', $name)->firstOrFail()->id);
    }

    private function in(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function url(string $path): string
    {
        return "/app/al-noor/{$path}";
    }
}
