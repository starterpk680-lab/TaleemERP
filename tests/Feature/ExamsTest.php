<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\AuditLog;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Models\Exams\ExamResult;
use App\Models\Exams\QuestionPaper;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Communication\ResultMessages;
use App\Modules\Exams\ExamService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamsTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private SchoolClass $class;

    private Section $a;

    private Section $b;

    /** @var array<string, int> name => id */
    private array $students = [];

    /** @var array<string, int> code => subject id */
    private array $subjects = [];

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 5', 'numeric_level' => 5, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        foreach ([['English', 'ENG', false], ['Maths', 'MATH', false], ['Computer', 'COMP', true]] as [$n, $c, $opt]) {
            $this->post($this->url('academics/subjects'), ['name' => $n, 'code' => $c, 'type' => 'theory', 'is_optional' => $opt])->assertSessionHasNoErrors();
        }
        [$this->class, $this->a, $this->b, $this->subjects] = $this->inTenant(function () {
            $c = SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail();

            return [$c, $c->sections()->where('name', 'A')->firstOrFail(), $c->sections()->where('name', 'B')->firstOrFail(), Subject::query()->pluck('id', 'code')->all()];
        });
        $this->put($this->url('academics/class-subjects'), ['session_id' => $this->acSession()->id, 'class_id' => $this->class->id, 'rows' => [
            ['subject_id' => $this->subjects['ENG'], 'total_marks_default' => 100],
            ['subject_id' => $this->subjects['MATH'], 'total_marks_default' => 50],
            ['subject_id' => $this->subjects['COMP'], 'total_marks_default' => 50],
        ]])->assertSessionHasNoErrors();
        foreach (['Ahmed' => $this->a, 'Bilal' => $this->a, 'Fatima' => $this->b, 'Hira' => $this->b] as $name => $section) {
            $this->post($this->url('students'), [
                'name' => $name, 'gender' => in_array($name, ['Fatima', 'Hira']) ? 'female' : 'male', 'admission_date' => '2026-04-05',
                'session_id' => $this->acSession()->id, 'section_id' => $section->id,
                'father' => ['name' => "Father {$name}", 'phone' => '0300 11100'.strlen($name).ord($name[0]) % 10], 'mother' => ['name' => "Mother {$name}"],
            ])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        $this->post($this->url('exams'), ['session_id' => $this->acSession()->id, 'name' => 'First term', 'type' => 'term', 'start_date' => '2026-12-01', 'end_date' => '2026-12-08'])->assertSessionHasNoErrors();
        $this->exam = $this->inTenant(fn () => Exam::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->post($this->url("exams/{$this->exam->id}/classes"), ['class_ids' => [$this->class->id]])->assertSessionHasNoErrors();
    }

    public function test_results_can_be_calculated_for_one_class(): void
    {
        // The results page sends class_id ("Calculate Class 5"); this used to fail with a server error.
        $this->enter('ENG', ['Ahmed' => 70, 'Bilal' => 50, 'Fatima' => 90, 'Hira' => 30])->assertOk();
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"), ['class_id' => $this->class->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(4, $this->inTenant(fn () => ExamResult::query()->where('exam_id', $this->exam->id)->where('class_id', $this->class->id)->count()));
        $this->postJson($this->url("exams/{$this->exam->id}/results/calculate"), ['class_id' => $this->class->id])->assertOk()->assertJsonPath('students', 4);
    }

    /** The new classes often start right after the final exam; its results stay, and can still be corrected. */
    public function test_results_stay_when_the_students_are_already_in_the_next_class(): void
    {
        $this->post($this->url('academics/sessions'), ['name' => '2027-28', 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-28'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 6', 'numeric_level' => 6, 'sections' => ['A']])->assertSessionHasNoErrors();
        [$next, $six] = $this->inTenant(fn () => [AcademicSession::query()->where('name', '2027-28')->firstOrFail(), SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 6')->with('sections')->firstOrFail()]);
        foreach (['ENG' => 80, 'MATH' => 40, 'COMP' => 40] as $code => $marks) {
            $this->enter($code, array_fill_keys(['Ahmed', 'Bilal', 'Fatima', 'Hira'], $marks))->assertOk();
        }
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $names = fn () => $this->inTenant(fn () => ExamResult::query()->where('exam_id', $this->exam->id)->with('student:id,name')->get()->map(fn ($r) => array_search($r->student_id, $this->students, true))->sort()->values()->all());
        $this->assertSame(['Ahmed', 'Bilal', 'Fatima', 'Hira'], $names());

        // Up, again, passed out, and one who left the school.
        $this->post($this->url('students/promotion'), [
            'from_session_id' => $this->exam->session_id, 'to_session_id' => $next->id, 'to_class_id' => $six->id, 'to_section_id' => $six->sections->first()->id, 'repeat_section_id' => $this->a->id, 'date' => '2027-02-25',
            'decisions' => [$this->students['Ahmed'] => ['action' => 'promote'], $this->students['Bilal'] => ['action' => 'repeat'], $this->students['Fatima'] => ['action' => 'graduate'], $this->students['Hira'] => ['action' => 'leave']],
        ])->assertSessionHasNoErrors();

        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->assertSame(['Ahmed', 'Bilal', 'Fatima'], $names());
        $this->enter('ENG', ['Ahmed' => 95])->assertOk();
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(175.0, $this->inTenant(fn () => (float) ExamResult::query()->where('student_id', $this->students['Ahmed'])->value('obtained')), 0.01);
    }

    public function test_result_sms_goes_to_each_parent_after_publishing(): void
    {
        Http::fake(['sms.example.pk/*' => Http::response(['status' => 'OK', 'id' => 'r-1'])]);
        $this->post($this->url('communication/providers'), ['driver' => 'http', 'name' => 'PK SMS', 'url' => 'https://sms.example.pk/api/send', 'method' => 'GET', 'body_format' => 'form',
            'params' => "to={to}\nmsg={message}", 'phone_format' => 'intl', 'success_contains' => 'OK'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => MessageProvider::query()->update(['is_active' => true]));
        $this->put($this->url('settings/notifications'), ['sms_enabled' => true, 'whatsapp_enabled' => false, 'fee_reminders' => false, 'fee_reminder_day' => 10, 'sms_language' => 'en', 'result_sms' => true, 'result_sms_delay' => 30])->assertSessionHasNoErrors();
        // Ahmed and Bilal are brothers: the same father's phone.
        $this->inTenant(fn () => Guardian::query()->where('name', 'Father Bilal')->update(['phone' => '+923001110055']));

        $this->enter('ENG', ['Ahmed' => 90, 'Bilal' => 60, 'Fatima' => 75, 'Hira' => 10])->assertOk();
        $this->enter('MATH', ['Ahmed' => 40, 'Bilal' => 30, 'Fatima' => 35, 'Hira' => 25])->assertOk();
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasNoErrors();
        $due = $this->exam->fresh()->results_sms_at;
        $this->assertNotNull($due);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($due), 1);
        $this->get($this->url("exams/{$this->exam->id}"))->assertInertia(fn (Assert $p) => $p->where('resultSms.due_at', fn ($v) => $v !== null)->where('resultSms.students', 4));

        // Not before it is due; nobody needs the website open, the scheduler sends it.
        $this->assertSame(0, ResultMessages::sendDue());
        $this->travel(31)->minutes();
        $this->assertSame(4, ResultMessages::sendDue());
        $msgs = $this->inTenant(fn () => Message::query()->get()->keyBy('student_id'));
        $this->assertCount(4, $msgs); // one per child, brothers included
        $this->assertSame($msgs[$this->students['Ahmed']]->to, $msgs[$this->students['Bilal']]->to);
        $this->assertStringContainsString('Congratulations! Ahmed', $msgs[$this->students['Ahmed']]->body);
        $this->assertStringContainsString('position 1st', $msgs[$this->students['Ahmed']]->body);
        $this->assertStringContainsString('130/150 marks (86.67%)', $msgs[$this->students['Ahmed']]->body);
        $this->assertStringContainsString('Hira', $msgs[$this->students['Hira']]->body);
        $this->assertStringContainsString('did not pass First term', $msgs[$this->students['Hira']]->body);
        $this->assertStringContainsString('Weak in: English', $msgs[$this->students['Hira']]->body);

        // Never twice; "send again" after a correction sends to everyone.
        $this->assertSame(0, ResultMessages::sendDue());
        $this->post($this->url("exams/{$this->exam->id}/result-sms"), ['action' => 'now'])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->inTenant(fn () => Message::query()->count()));
        $this->post($this->url("exams/{$this->exam->id}/result-sms"), ['action' => 'again'])->assertSessionHasNoErrors();
        $this->assertSame(8, $this->inTenant(fn () => Message::query()->count()));

        // Unpublishing before it is due stops it.
        $this->post($this->url("exams/{$this->exam->id}/unpublish"))->assertSessionHasNoErrors();
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasNoErrors();
        $this->assertNotNull($this->exam->fresh()->results_sms_at);
        $this->post($this->url("exams/{$this->exam->id}/unpublish"))->assertSessionHasNoErrors();
        $this->assertNull($this->exam->fresh()->results_sms_at);
        // Switched off in settings: publishing plans nothing.
        $this->put($this->url('settings/notifications'), ['sms_enabled' => true, 'whatsapp_enabled' => false, 'fee_reminders' => false, 'fee_reminder_day' => 10, 'sms_language' => 'en', 'result_sms' => false])->assertSessionHasNoErrors();
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasNoErrors();
        $this->assertNull($this->exam->fresh()->results_sms_at);
    }

    public function test_principal_corrects_published_marks_with_a_reason(): void
    {
        $this->enter('ENG', ['Ahmed' => 70, 'Bilal' => 50, 'Fatima' => 90, 'Hira' => 30])->assertOk();
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasNoErrors();
        // Pretend the result SMS already went to Hira's parents.
        $this->inTenant(fn () => DB::table('exam_result_sms')->insert(['institution_id' => $this->school->id, 'exam_id' => $this->exam->id, 'student_id' => $this->students['Hira'], 'outcome' => 'queued', 'queued_at' => now()]));
        $url = $this->url("exams/{$this->exam->id}/papers/{$this->paper('ENG')->id}/marks");
        $hira = fn ($m) => ['entries' => [['student_id' => $this->students['Hira'], 'marks' => $m]]];

        // The exam controller enters marks normally, but not after publishing, and cannot unpublish.
        $controller = $this->makeStaff($this->school, 'exam_controller');
        $this->actingAs($controller)->postJson($url, $hira(45) + ['reason' => 'Totalling mistake'])->assertStatus(422)->assertJsonValidationErrors('marks');
        $this->actingAs($controller)->post($this->url("exams/{$this->exam->id}/unpublish"))->assertForbidden();

        // The principal corrects, but only with a reason.
        $principal = $this->makeStaff($this->school, 'principal');
        $this->actingAs($principal)->get($url)->assertInertia(fn (Assert $p) => $p->where('exam.can_correct', true));
        $this->actingAs($principal)->postJson($url, $hira(45))->assertStatus(422)->assertJsonValidationErrors('reason');
        $before = $this->res('Hira')->obtained;
        $this->actingAs($principal)->postJson($url, $hira(45) + ['reason' => 'Totalling mistake on page 2'])->assertOk();
        $this->assertTrue($this->exam->fresh()->isPublished()); // never unpublished
        $this->assertSame(45.0, (float) $this->res('Hira')->subjects[0]['obtained'] ?? null);
        $this->assertNotEquals($before, $this->res('Hira')->obtained); // recalculated at once
        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'results.corrected')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Hira: 30 → 45', $log->description);
        $this->assertStringContainsString('Totalling mistake on page 2', $log->description);
        $this->assertSame('changed', DB::table('exam_result_sms')->where('student_id', $this->students['Hira'])->value('outcome'));
        $this->actingAs($principal)->get($this->url("exams/{$this->exam->id}"))->assertInertia(fn (Assert $p) => $p->where('resultSms.changed', 1)->where('can.correct', true));
        // The principal may unpublish.
        $this->actingAs($principal)->post($this->url("exams/{$this->exam->id}/unpublish"))->assertSessionHasNoErrors();
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function acSession(): AcademicSession
    {
        return $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
    }

    private function paper(string $code): ExamPaper
    {
        return $this->inTenant(fn () => ExamPaper::query()->where('exam_id', $this->exam->id)->where('subject_id', $this->subjects[$code])->firstOrFail());
    }

    /** @param array<string, int|float|string|null> $marks name => marks ('A' = absent) */
    public function test_record_locking_for_marks_before_publishing(): void
    {
        $this->put($this->url('settings/locking'), ['student_attendance' => 'on_save', 'staff_attendance' => 'open', 'exam_marks' => 'on_save', 'homework' => 'open', 'diary' => 'open'])->assertSessionHasNoErrors();
        $teacher = $this->teacherFor('ENG');
        $this->actingAs($teacher);
        $this->enter('ENG', ['Ahmed' => 70, 'Bilal' => 50])->assertOk();
        // Typing mistakes can be fixed for 10 minutes.
        $this->enter('ENG', ['Ahmed' => 75])->assertOk();
        $this->travel(11)->minutes();
        $this->enter('ENG', ['Ahmed' => 80])->assertStatus(422)->assertJsonValidationErrors('locked');
        // Marks not entered yet can still be typed; unchanged saved marks are fine.
        $this->enter('ENG', ['Ahmed' => 75, 'Fatima' => 66])->assertOk();
        $p = $this->paper('ENG');
        $this->get($this->url("exams/{$this->exam->id}/papers/{$p->id}/marks"))->assertInertia(fn ($pg) => $pg->where('students.0.locked', true)->where('lockRule.can_override', false));

        // The principal corrects with a reason; it is in the audit log.
        $principal = $this->makeStaff($this->school, 'principal');
        $this->app['auth']->forgetGuards();
        $this->actingAs($principal);
        $this->enter('ENG', ['Ahmed' => 80])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson($this->url("exams/{$this->exam->id}/papers/{$p->id}/marks"), ['reason' => 'Re-checked the paper', 'entries' => [['student_id' => $this->students['Ahmed'], 'marks' => 80, 'is_absent' => false]]])->assertOk();
        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'record.locked_edit')->sole();
        $this->assertStringContainsString('Ahmed 75 → 80', $log->description);
        $this->assertStringContainsString('Re-checked the paper', $log->description);
    }

    private function enter(string $code, array $marks): TestResponse
    {
        $p = $this->paper($code);

        return $this->postJson($this->url("exams/{$this->exam->id}/papers/{$p->id}/marks"), ['entries' => collect($marks)->map(fn ($m, $name) => ['student_id' => $this->students[$name], 'marks' => $m === 'A' ? null : $m, 'is_absent' => $m === 'A'])->values()->all()]);
    }

    private function res(string $name): ExamResult
    {
        return $this->inTenant(fn () => ExamResult::query()->where('exam_id', $this->exam->id)->where('student_id', $this->students[$name])->firstOrFail());
    }

    private function teacherFor(string $code): User
    {
        $user = $this->makeStaff($this->school, 'teacher');
        $this->inTenant(function () use ($user, $code) {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-'.$user->id, 'name' => $user->name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $user->id, 'branch_id' => $this->class->branch_id]);
            $e->save();
            ClassSubject::query()->where('class_id', $this->class->id)->where('subject_id', $this->subjects[$code])->update(['teacher_id' => $e->id]);
        });

        return $user;
    }

    public function test_date_sheet_is_built_from_class_subjects_and_prints(): void
    {
        $this->get($this->url("exams/{$this->exam->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/exams/show')->has('papers', 3)->where('papers.0.students', 4));
        $math = $this->paper('MATH');
        $this->assertSame(50.0, $math->total_marks);
        // Adding again skips existing papers.
        $this->post($this->url("exams/{$this->exam->id}/classes"), ['class_ids' => [$this->class->id]])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->inTenant(fn () => ExamPaper::query()->count()));
        // Duplicate subject rejected.
        $this->post($this->url("exams/{$this->exam->id}/papers"), ['class_id' => $this->class->id, 'subject_id' => $this->subjects['MATH'], 'total_marks' => 50])->assertSessionHasErrors('subject_id');
        $this->put($this->url("exams/{$this->exam->id}/papers/{$math->id}"), ['date' => '2026-12-02', 'start_time' => '08:30', 'end_time' => '10:30', 'total_marks' => 50, 'pass_marks' => 20, 'room' => 'Hall'])->assertSessionHasNoErrors();
        $this->put($this->url("exams/{$this->exam->id}/papers/{$math->id}"), ['total_marks' => 50, 'start_time' => '10:00', 'end_time' => '09:00'])->assertSessionHasErrors('end_time');

        $this->get($this->url("exams/{$this->exam->id}/date-sheet"))->assertOk()->assertSee('Date sheet')->assertSee('Maths')->assertSee('8:30 AM');
        $pdf = $this->get($this->url("exams/{$this->exam->id}/date-sheet?pdf=1"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_marks_are_validated_against_total_and_autosaved(): void
    {
        $this->enter('MATH', ['Ahmed' => 51])->assertStatus(422)->assertJsonValidationErrors('entries.0.marks');
        $this->enter('MATH', ['Ahmed' => -1])->assertStatus(422);
        $this->enter('MATH', ['Ahmed' => 'abc'])->assertStatus(422);
        $this->assertSame(0, $this->inTenant(fn () => ExamMark::query()->count()));

        $this->enter('MATH', ['Ahmed' => 45.5, 'Bilal' => 'A', 'Fatima' => null])->assertOk()->assertJson(['saved' => 2]);
        $rows = $this->inTenant(fn () => ExamMark::query()->get()->keyBy('student_id'));
        $this->assertSame(45.5, $rows[$this->students['Ahmed']]->marks);
        $this->assertTrue($rows[$this->students['Bilal']]->is_absent);
        $this->assertNull($rows[$this->students['Bilal']]->marks);
        // Saving the same values again changes nothing.
        $this->enter('MATH', ['Ahmed' => 45.5])->assertOk()->assertJson(['saved' => 0]);

        // A student from another institution or class cannot be marked.
        $p = $this->paper('MATH');
        $this->postJson($this->url("exams/{$this->exam->id}/papers/{$p->id}/marks"), ['entries' => [['student_id' => 999999, 'marks' => 10]]])->assertStatus(422);

        // Total cannot drop below marks already given.
        $this->put($this->url("exams/{$this->exam->id}/papers/{$p->id}"), ['total_marks' => 40])->assertSessionHasErrors('total_marks');

        $this->get($this->url("exams/{$this->exam->id}/papers/{$p->id}/marks"))->assertOk()
            ->assertInertia(fn (Assert $pg) => $pg->component('tenant/exams/marks')->has('students', 4)->where('paper.total_marks', 50)->where('paper.pass_marks', 20));
    }

    public function test_teachers_enter_marks_only_for_their_subjects(): void
    {
        $teacher = $this->teacherFor('ENG');
        $eng = $this->paper('ENG');
        $math = $this->paper('MATH');
        $this->actingAs($teacher);
        $this->get($this->url("exams/{$this->exam->id}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('papers.0.can_enter', fn ($v) => true)->where('can.edit', false));
        $this->get($this->url("exams/{$this->exam->id}/papers/{$eng->id}/marks"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('papers', 1));
        $this->get($this->url("exams/{$this->exam->id}/papers/{$math->id}/marks"))->assertForbidden();
        $this->enter('ENG', ['Ahmed' => 70])->assertOk();
        $this->enter('MATH', ['Ahmed' => 30])->assertForbidden();
        // Teachers cannot calculate, publish or edit the date sheet.
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertForbidden();
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertForbidden();
        $this->post($this->url("exams/{$this->exam->id}/papers"), ['class_id' => $this->class->id, 'subject_id' => $this->subjects['ENG'], 'total_marks' => 5])->assertForbidden();
    }

    public function test_results_totals_grades_pass_fail_and_positions_with_ties(): void
    {
        $this->put($this->url('settings/grading'), ['pass_percentage' => 40, 'fail_rule' => 'any_subject', 'position_pass_only' => true, 'scale' => [['grade' => 'A+', 'min' => 80], ['grade' => 'A', 'min' => 70], ['grade' => 'B', 'min' => 60], ['grade' => 'C', 'min' => 50], ['grade' => 'D', 'min' => 40], ['grade' => 'F', 'min' => 0]]])->assertSessionHasNoErrors();
        // English /100, Maths /50, Computer /50 (optional).
        $this->enter('ENG', ['Ahmed' => 90, 'Bilal' => 80, 'Fatima' => 80, 'Hira' => 95]);
        $this->enter('MATH', ['Ahmed' => 30, 'Bilal' => 40, 'Fatima' => 40, 'Hira' => 10]);
        $this->enter('COMP', ['Ahmed' => 40, 'Bilal' => 40]); // girls did not take Computer

        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();

        $ahmed = $this->res('Ahmed');   // 160/200 = 80%
        $bilal = $this->res('Bilal');   // 160/200 = 80% (tie)
        $fatima = $this->res('Fatima'); // 120/150 = 80% (tie, optional subject skipped)
        $hira = $this->res('Hira');     // 105/150 = 70% but failed Maths (10 < 20)

        $this->assertSame([160.0, 200.0, 80.0, 'A+', 'pass'], [$ahmed->obtained, $ahmed->total, $ahmed->percentage, $ahmed->grade, $ahmed->result]);
        $this->assertSame([120.0, 150.0, 80.0], [$fatima->obtained, $fatima->total, $fatima->percentage]);
        $this->assertCount(2, $fatima->subjects);
        $this->assertSame(['fail', 1, null], [$hira->result, $hira->failed_subjects, $hira->position_class]);
        // Competition ranking: three-way tie for 1st.
        $this->assertSame([1, 1, 1], [$ahmed->position_class, $bilal->position_class, $fatima->position_class]);
        $this->assertSame([1, 1, 1], [$ahmed->position_section, $bilal->position_section, $fatima->position_section]);
        $this->assertSame(['A+', 'F'], [collect($hira->subjects)->firstWhere('subject', 'English')['grade'], collect($hira->subjects)->firstWhere('subject', 'Maths')['grade']]);

        // Percentage-only rule: Hira passes and is ranked 4th.
        $this->put($this->url('settings/grading'), ['pass_percentage' => 40, 'fail_rule' => 'percentage', 'position_pass_only' => true, 'scale' => [['grade' => 'A', 'min' => 70], ['grade' => 'F', 'min' => 0]]])->assertSessionHasNoErrors();
        $this->enter('ENG', ['Bilal' => 70]); // Bilal now 150/200 = 75%
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 3, 4], [$this->res('Ahmed')->position_class, $this->res('Fatima')->position_class, $this->res('Bilal')->position_class, $this->res('Hira')->position_class]);
        $this->assertSame([2, 2], [$this->res('Bilal')->position_section, $this->res('Hira')->position_section]);
        $this->assertSame('pass', $this->res('Hira')->result);
    }

    public function test_calculate_and_publish_results_from_the_app(): void
    {
        $this->enter('ENG', ['Ahmed' => 90, 'Bilal' => 80, 'Fatima' => 80, 'Hira' => 95]);
        $this->enter('MATH', ['Ahmed' => 30, 'Bilal' => 40, 'Fatima' => 40, 'Hira' => 10]);
        $token = $this->owner->createToken('phone')->plainTextToken;
        $api = fn () => $this->withToken($token);
        $id = $this->exam->id;

        // Publishing before calculating is refused, like on the website.
        $api()->postJson("/api/v1/admin/exams/{$id}/publish")->assertUnprocessable()->assertJsonValidationErrors('exam');
        $api()->postJson("/api/v1/admin/exams/{$id}/results/calculate")->assertOk()->assertJsonPath('students', 4);
        $res = $api()->getJson("/api/v1/admin/exams/{$id}/results")->assertOk()->assertJsonPath('summary.students', 4)->assertJsonPath('can.publish', true)->assertJsonPath('exam.published', false)->json();
        $this->assertCount(4, $res['results']);

        $api()->postJson("/api/v1/admin/exams/{$id}/publish")->assertOk();
        $api()->getJson("/api/v1/admin/exams/{$id}/results")->assertJsonPath('exam.published', true);
        // Published results are locked: recalculating needs unpublish first.
        $api()->postJson("/api/v1/admin/exams/{$id}/results/calculate")->assertUnprocessable();
        $api()->postJson("/api/v1/admin/exams/{$id}/unpublish")->assertOk();
        $this->assertNull($this->exam->fresh()->published_at);

        $t = $this->makeStaff($this->school, 'teacher')->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($t)->postJson("/api/v1/admin/exams/{$id}/publish")->assertForbidden();
    }

    /** Live bug: a class with a paper but no students (and a paper dated after the exam) made "Calculate results" fail with 500. */
    public function test_calculate_with_an_empty_class_and_a_late_paper(): void
    {
        $this->post($this->url('academics/classes'), ['name' => 'Class 2', 'numeric_level' => 2, 'sections' => ['A']])->assertSessionHasNoErrors();
        $c2 = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 2')->firstOrFail());
        $this->post($this->url("exams/{$this->exam->id}/papers"), ['class_id' => $c2->id, 'subject_id' => $this->subjects['ENG'], 'total_marks' => 100, 'date' => '2026-12-12'])->assertSessionHasNoErrors();
        // A single paper for a subject that is not in the class's subject list, with times.
        $bio = $this->inTenant(fn () => Subject::query()->create(['name' => 'Biology', 'code' => 'BIO', 'type' => 'theory']));
        $this->post($this->url("exams/{$this->exam->id}/papers"), ['class_id' => $this->class->id, 'subject_id' => $bio->id, 'total_marks' => 100, 'date' => '2026-12-09', 'start_time' => '16:54', 'end_time' => '17:57'])->assertSessionHasNoErrors();
        $this->subjects['BIO'] = $bio->id;
        foreach (['ENG' => 70, 'MATH' => 30, 'COMP' => 40, 'BIO' => 'A'] as $code => $m) {
            $this->enter($code, ['Ahmed' => $m, 'Bilal' => $m === 'A' ? 55 : $m, 'Fatima' => $m, 'Hira' => $m])->assertOk();
        }
        $this->withoutExceptionHandling();
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();

        // Ahmed moves to Class 2 after results were calculated: recalculating must not fail.
        $this->inTenant(fn () => StudentEnrollment::query()->where('student_id', $this->students['Ahmed'])->update(['class_id' => $c2->id, 'section_id' => $c2->sections()->value('id')]));
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->assertSame($c2->id, $this->inTenant(fn () => ExamResult::query()->where('student_id', $this->students['Ahmed'])->sole()->class_id));
    }

    public function test_missing_marks_make_result_incomplete_and_absent_counts_as_zero(): void
    {
        $this->enter('ENG', ['Ahmed' => 60, 'Bilal' => 'A', 'Fatima' => 50, 'Hira' => 50]);
        $this->enter('MATH', ['Ahmed' => 30, 'Bilal' => 30, 'Fatima' => 30]); // Hira missing
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $this->assertSame(['incomplete', null, '-'], [$this->res('Hira')->result, $this->res('Hira')->position_class, $this->res('Hira')->grade]);
        $bilal = $this->res('Bilal');
        $this->assertSame([30.0, 150.0, 'fail'], [$bilal->obtained, $bilal->total, $bilal->result]);
        $this->assertTrue(collect($bilal->subjects)->firstWhere('subject', 'English')['absent']);

        $this->get($this->url("exams/{$this->exam->id}/results?class={$this->class->id}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('tenant/exams/results')->has('results', 4)->where('summary.incomplete', 1)->where('summary.fail', 1));
    }

    public function test_publish_locks_marks_and_report_cards_print(): void
    {
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasErrors('exam'); // nothing calculated
        $this->enter('ENG', ['Ahmed' => 70, 'Bilal' => 60, 'Fatima' => 50, 'Hira' => 40]);
        $this->enter('MATH', ['Ahmed' => 35, 'Bilal' => 30, 'Fatima' => 25, 'Hira' => 20]);
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasNoErrors();
        $ahmed = $this->res('Ahmed');
        $this->post($this->url("exams/{$this->exam->id}/results/remarks"), ['remarks' => [$ahmed->id => 'Very good effort.']])->assertSessionHasNoErrors();

        $this->get($this->url("exams/{$this->exam->id}/report-cards?class={$this->class->id}"))->assertOk()->assertSee('REPORT CARD')->assertSee('Very good effort.')->assertSee('Provisional');
        $this->post($this->url("exams/{$this->exam->id}/publish"))->assertSessionHasNoErrors();
        $this->assertNotNull($this->exam->fresh()->published_at);

        // Locked for teachers; the owner (like the principal) may correct, but only with a reason.
        $this->enter('ENG', ['Ahmed' => 10])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->post($this->url("exams/{$this->exam->id}/results/calculate"))->assertSessionHasErrors('exam');
        $this->delete($this->url("exams/{$this->exam->id}"))->assertSessionHasErrors('exam');

        $this->get($this->url("exams/{$this->exam->id}/report-cards?student={$this->students['Ahmed']}"))->assertOk()->assertDontSee('Provisional')->assertSee('Ahmed')->assertSee('1st');
        $pdf = $this->get($this->url("exams/{$this->exam->id}/report-cards?class={$this->class->id}&pdf=1"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get($this->url("exams/{$this->exam->id}/results/export?class={$this->class->id}"))->assertOk();

        // Result history on the student profile.
        $this->get($this->url("students/{$this->students['Ahmed']}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('results', 1)->where('results.0.published', true)->where('results.0.position', 1));

        $this->post($this->url("exams/{$this->exam->id}/unpublish"))->assertSessionHasNoErrors();
        $this->enter('ENG', ['Ahmed' => 10])->assertOk();
    }

    public function test_question_paper_save_sanitize_duplicate_and_pdf(): void
    {
        $this->post($this->url('question-papers'), ['title' => 'Class 5 English', 'class_id' => $this->class->id, 'subject_id' => $this->subjects['ENG']])->assertRedirectContains('/question-papers/');
        $qp = $this->inTenant(fn () => QuestionPaper::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->get($this->url("question-papers/{$qp->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/question-papers/edit')->has('paper.content.sections', 1));

        $content = ['sections' => [
            ['id' => 'sec-1', 'title' => 'Section A', 'title_ur' => 'حصہ اول', 'instructions' => '<p onclick="x()">Choose <b>one</b></p><script>alert(1)</script>', 'questions' => [
                ['id' => 'q-1', 'type' => 'mcq', 'marks' => 1, 'text' => 'H<sub>2</sub>O is <a href="javascript:alert(1)">water</a><img src=x onerror=alert(1)>', 'text_ur' => '<b>پانی</b> کیا ہے؟', 'options' => [['text' => 'Yes', 'text_ur' => 'ہاں'], ['text' => 'No']]],
                ['id' => 'q-2', 'type' => 'long', 'marks' => '5', 'text' => 'Explain.', 'lines' => 99, 'image' => 'not-a-real-uuid-0000000000'],
                ['type' => 'evil', 'marks' => 2, 'text' => 'Unknown type becomes short'],
            ]],
        ]];
        $this->putJson($this->url("question-papers/{$qp->id}"), ['title' => 'Class 5 English — Term', 'class_id' => $this->class->id, 'subject_id' => $this->subjects['ENG'], 'header' => ['exam_title' => 'First Term', 'time_allowed' => '2 hours', 'instructions' => 'Attempt <i>all</i>.<style>x</style>', 'instructions_ur' => 'تمام سوالات حل کریں', 'show_logo' => true], 'content' => $content, 'status' => 'final'])->assertOk();
        $qp->refresh();
        $q = $qp->content['sections'][0]['questions'];
        $this->assertSame('Choose <b>one</b>', $qp->content['sections'][0]['instructions']);
        $this->assertSame('H<sub>2</sub>O is water', $q[0]['text']);
        $this->assertSame('پانی کیا ہے؟', $q[0]['text_ur']);
        $this->assertSame(30, $q[1]['lines']);
        $this->assertNull($q[1]['image']);
        $this->assertSame('short', $q[2]['type']);
        $this->assertSame(8.0, $qp->total_marks);
        $this->assertSame(['final', 'Attempt <i>all</i>.'], [$qp->status, $qp->header['instructions']]);

        // Images must belong to this institution.
        $up = $this->post($this->url('question-papers/images'), ['image' => UploadedFile::fake()->image('diagram.png', 200, 120)])->assertOk()->json();
        $content['sections'][0]['questions'][1]['image'] = $up['uuid'];
        $this->putJson($this->url("question-papers/{$qp->id}"), ['title' => 'Class 5 English — Term', 'header' => $qp->header, 'content' => $content])->assertOk();
        $this->assertSame($up['uuid'], $qp->fresh()->content['sections'][0]['questions'][1]['image']);

        // Print (Nastaliq web font) and server PDF.
        $this->get($this->url("question-papers/{$qp->id}/print"))->assertOk()->assertSee('noto-nastaliq-urdu.woff2')->assertSee('حصہ اول')->assertSee('H<sub>2</sub>O', false)->assertDontSee('onerror', false);
        $this->assertStringContainsString('class="lines"', $this->get($this->url("question-papers/{$qp->id}/print"))->getContent());
        // Older classes write on a separate answer sheet: no lines on the paper.
        $this->putJson($this->url("question-papers/{$qp->id}"), ['title' => $qp->fresh()->title, 'header' => [...$qp->fresh()->header, 'show_answer_lines' => false], 'content' => $qp->fresh()->content])->assertOk();
        $this->assertFalse($qp->fresh()->header['show_answer_lines']);
        $this->assertStringNotContainsString('class="lines"', $this->get($this->url("question-papers/{$qp->id}/print"))->getContent());
        $pdf = $this->get($this->url("question-papers/{$qp->id}/print?pdf=1"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Duplicate.
        $this->post($this->url("question-papers/{$qp->id}/duplicate"))->assertRedirectContains('/question-papers/');
        $copy = $this->inTenant(fn () => QuestionPaper::query()->withoutGlobalScope('branch')->latest('id')->firstOrFail());
        $this->assertNotSame($qp->id, $copy->id);
        $this->assertSame(['Copy of Class 5 English — Term', 'draft', 8.0], [$copy->title, $copy->status, $copy->total_marks]);
        $this->get($this->url('question-papers'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('papers.data', 2));

        // Teachers (no delete permission) cannot delete.
        $this->actingAs($this->makeStaff($this->school, 'teacher'));
        $this->delete($this->url("question-papers/{$qp->id}"))->assertForbidden();
    }

    public function test_question_paper_edit_conflict_is_reported(): void
    {
        $this->post($this->url('question-papers'), ['title' => 'Maths'])->assertRedirect();
        $qp = $this->inTenant(fn () => QuestionPaper::query()->withoutGlobalScope('branch')->firstOrFail());
        $stale = $qp->updated_at->toIso8601String();
        $other = $this->makeStaff($this->school, 'teacher');
        $this->travel(5)->seconds();
        $this->actingAs($other)->putJson($this->url("question-papers/{$qp->id}"), ['title' => 'Maths v2', 'header' => [], 'content' => ['sections' => []], 'updated_at' => $stale])->assertOk();
        $this->actingAs($this->owner)->putJson($this->url("question-papers/{$qp->id}"), ['title' => 'Maths mine', 'header' => [], 'content' => ['sections' => []], 'updated_at' => $stale])->assertStatus(409);
        $this->assertSame('Maths v2', $qp->fresh()->title);
    }

    public function test_tenant_isolation(): void
    {
        $this->enter('ENG', ['Ahmed' => 70]);
        $this->post($this->url('question-papers'), ['title' => 'Secret paper'])->assertRedirect();
        $qp = $this->inTenant(fn () => QuestionPaper::query()->withoutGlobalScope('branch')->firstOrFail());
        $eng = $this->paper('ENG');

        [$other, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner);
        $this->get("/app/other/exams/{$this->exam->id}")->assertNotFound();
        $this->get("/app/other/exams/{$this->exam->id}/papers/{$eng->id}/marks")->assertNotFound();
        $this->postJson("/app/other/exams/{$this->exam->id}/papers/{$eng->id}/marks", ['entries' => [['student_id' => $this->students['Ahmed'], 'marks' => 1]]])->assertNotFound();
        $this->get("/app/other/exams/{$this->exam->id}/report-cards?class={$this->class->id}")->assertNotFound();
        $this->get("/app/other/question-papers/{$qp->id}")->assertNotFound();
        $this->get("/app/other/question-papers/{$qp->id}/print")->assertNotFound();
        $this->get('/app/other/question-papers')->assertOk()->assertInertia(fn (Assert $p) => $p->has('papers.data', 0));
        // A question paper in the other school cannot reference this school's class.
        $this->post('/app/other/question-papers', ['title' => 'X', 'class_id' => $this->class->id])->assertSessionHasErrors('class_id');
        $this->assertSame(70.0, $this->inTenant(fn () => ExamMark::query()->first()->marks));
        $this->assertNotNull($other);
    }

    public function test_module_gate(): void
    {
        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'max_students' => 100, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $plan->syncModules(['students']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->get($this->url('exams'))->assertForbidden();
        $this->get($this->url('question-papers'))->assertForbidden();
        $this->get($this->url("students/{$this->students['Ahmed']}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('results', null));
    }

    public function test_grade_lookup(): void
    {
        $scale = [['grade' => 'A', 'min' => 80], ['grade' => 'B', 'min' => 60], ['grade' => 'F', 'min' => 0]];
        $this->assertSame(['A', 'B', 'B', 'F'], [ExamService::gradeFor(80, $scale), ExamService::gradeFor(79.99, $scale), ExamService::gradeFor(60, $scale), ExamService::gradeFor(0, $scale)]);
    }

    /** Phase 9: the app's marks entry uses the same sheet and rules as the website. */
    public function test_teacher_enters_marks_from_the_app(): void
    {
        $teacher = $this->teacherFor('ENG');
        $eng = $this->paper('ENG');
        $math = $this->paper('MATH');
        $token = $teacher->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $api = fn () => $this->flushHeaders()->withToken($token);

        $exams = $api()->getJson('/api/v1/teacher/exams')->assertOk()->json('exams');
        $this->assertSame(['English'], array_column($exams[0]['papers'], 'subject'));
        $this->assertSame(0, $exams[0]['papers'][0]['entered']);
        $sheet = $api()->getJson("/api/v1/teacher/exams/{$this->exam->id}/papers/{$eng->id}/marks")->assertOk()->json();
        $this->assertSame('English', $sheet['paper']['subject']);
        $this->assertNotEmpty($sheet['students']);
        $api()->getJson("/api/v1/teacher/exams/{$this->exam->id}/papers/{$math->id}/marks")->assertForbidden();
        $entries = [['student_id' => $this->students['Ahmed'], 'marks' => 72, 'is_absent' => false], ['student_id' => $this->students['Bilal'], 'marks' => null, 'is_absent' => true]];
        $api()->withHeader('Idempotency-Key', 'marks-eng-0001')->postJson("/api/v1/teacher/exams/{$this->exam->id}/papers/{$eng->id}/marks", ['entries' => $entries])->assertOk()->assertJsonPath('saved', 2);
        $api()->withHeader('Idempotency-Key', 'marks-eng-0001')->postJson("/api/v1/teacher/exams/{$this->exam->id}/papers/{$eng->id}/marks", ['entries' => $entries])->assertHeader('Idempotent-Replayed', 'true');
        $api()->postJson("/api/v1/teacher/exams/{$this->exam->id}/papers/{$eng->id}/marks", ['entries' => [['student_id' => $this->students['Ahmed'], 'marks' => 999]]])->assertUnprocessable();
        $this->assertSame(2, $api()->getJson('/api/v1/teacher/exams')->json('exams.0.papers.0.entered'));
    }
}
