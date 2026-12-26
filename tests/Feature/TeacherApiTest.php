<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\UserNotification;
use App\Models\Employee;
use App\Models\Extras\DiaryEntry;
use App\Models\Extras\Homework;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Mobile Phase 6: the teacher app (same rules as the website). */
class TeacherApiTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    private Section $b;

    private User $teacher;

    private ?string $teacherToken = null;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Karachi')); // Thursday
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$this->a, $this->b] = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->orderBy('name')->get()->all());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed Raza', '0300 1110001', $this->a], ['Sara Ali', '0300 1110003', $this->a], ['Bilal Khan', '0321 2220002', $this->b]] as [$name, $phone, $sec]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $sec->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        // Sana teaches Class 3 A only (class teacher).
        $this->teacher = $this->makeStaff($this->school, 'teacher', ['name' => 'Sana Teacher']);
        $this->inTenant(function () {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-1', 'name' => 'Sana Teacher', 'is_teacher' => true, 'status' => 'active', 'user_id' => $this->teacher->id, 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]);
            $e->save();
            $this->a->update(['class_teacher_id' => $e->id]);
        });
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function asTeacher(): static
    {
        $this->teacherToken ??= $this->teacher->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($this->teacherToken);
    }

    public function test_home_and_options_show_only_the_teachers_classes(): void
    {
        $home = $this->asTeacher()->getJson('/api/v1/teacher/home')->assertOk()
            ->assertJsonPath('can.attendance', true)->assertJsonPath('can.diary', true)->assertJsonPath('can.homework', true)->json();
        $this->assertSame(['Class 3 A'], array_column($home['registers'], 'label'));
        $this->assertSame(2, $home['registers'][0]['strength']);
        $this->assertNull($home['registers'][0]['sheet']);

        $opts = $this->asTeacher()->getJson('/api/v1/teacher/options')->assertOk()->json();
        $this->assertSame(['Class 3'], array_column($opts['diary_classes'], 'name'));
        $this->assertContains('photo', array_column($opts['submission_types'], 'value'));
    }

    public function test_teacher_takes_attendance_from_the_app_with_safe_retries(): void
    {
        $reg = $this->asTeacher()->getJson("/api/v1/teacher/attendance/{$this->a->id}")->assertOk()->assertJsonCount(2, 'students')->assertJsonPath('can_mark', true)->json();
        $marks = collect($reg['students'])->mapWithKeys(fn ($s) => [$s['id'] => ['status' => $s['name'] === 'Ahmed Raza' ? 'absent' : 'present']])->all();

        // Missing a student → the same message as the website.
        $this->asTeacher()->postJson("/api/v1/teacher/attendance/{$this->a->id}", ['date' => '2026-12-10', 'marks' => array_slice($marks, 0, 1, true)])->assertUnprocessable()->assertJsonValidationErrors('marks');

        $first = $this->asTeacher()->withHeader('Idempotency-Key', 'att-2026-12-10-a1')->postJson("/api/v1/teacher/attendance/{$this->a->id}", ['date' => '2026-12-10', 'marks' => $marks])
            ->assertOk()->assertJsonPath('sheet.present', 1)->assertJsonPath('sheet.absent', 1)->json();
        $this->assertStringStartsWith('Attendance saved', $first['message']);
        $this->asTeacher()->withHeader('Idempotency-Key', 'att-2026-12-10-a1')->postJson("/api/v1/teacher/attendance/{$this->a->id}", ['date' => '2026-12-10', 'marks' => $marks])
            ->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->asTeacher()->getJson("/api/v1/teacher/attendance/{$this->a->id}")->assertJsonPath('sheet.absent', 1)->assertJsonPath('students.0.status', 'absent');
        $this->asTeacher()->getJson('/api/v1/teacher/home')->assertJsonPath('registers.0.sheet.present', 1);

        // Section B is not hers.
        $this->asTeacher()->getJson("/api/v1/teacher/attendance/{$this->b->id}")->assertForbidden();
        $this->asTeacher()->postJson("/api/v1/teacher/attendance/{$this->b->id}", ['date' => '2026-12-10', 'marks' => [$this->students['Bilal Khan'] => ['status' => 'present']]])->assertForbidden();
        // No future dates.
        $this->asTeacher()->postJson("/api/v1/teacher/attendance/{$this->a->id}", ['date' => '2026-12-11', 'marks' => $marks])->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_diary_from_the_app_with_a_photo_reaches_parents(): void
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed Raza'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed Raza']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $parentId = $this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id);

        $res = $this->asTeacher()->post('/api/v1/teacher/diary', ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'entry_date' => '2026-12-10', 'body' => 'Fractions, Ex 3.1 done.', 'status' => 'published', 'files' => [UploadedFile::fake()->image('board.jpg', 1200, 900)]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('entry.status', 'published')->assertJsonCount(1, 'entry.attachments')->json();
        $this->assertStringContainsString('/api/v1/files/', $res['entry']['attachments'][0]['url']);
        $this->assertSame(1, UserNotification::query()->where('user_id', $parentId)->where('type', 'diary')->count());

        // Not her class.
        $other = $this->inTenant(function () {
            $c = (new SchoolClass)->forceFill(['name' => 'Class 4', 'numeric_level' => 4, 'status' => 'active', 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]);
            $c->save();

            return $c->id;
        });
        $this->asTeacher()->postJson('/api/v1/teacher/diary', ['class_id' => $other, 'entry_date' => '2026-12-10', 'body' => 'x', 'status' => 'published'])->assertUnprocessable()->assertJsonValidationErrors('class_id');

        $list = $this->asTeacher()->getJson('/api/v1/teacher/diary')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $id = $list[0]['id'];
        $this->asTeacher()->putJson("/api/v1/teacher/diary/{$id}", ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'entry_date' => '2026-12-10', 'body' => 'Fractions, Ex 3.1 and 3.2.', 'status' => 'published'])->assertOk()->assertJsonPath('message', 'Diary entry updated.');
        $this->asTeacher()->deleteJson("/api/v1/teacher/diary/{$id}")->assertOk();
        $this->assertSame(0, $this->inTenant(fn () => DiaryEntry::query()->count()));
    }

    public function test_homework_set_and_checked_from_the_app(): void
    {
        $this->asTeacher()->postJson('/api/v1/teacher/homework', ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'title' => 'Write 5 sentences', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11', 'submission_type' => 'text'])->assertCreated();
        $hw = $this->inTenant(fn () => Homework::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->asTeacher()->getJson('/api/v1/teacher/homework')->assertOk()->assertJsonPath('data.0.title', 'Write 5 sentences')->assertJsonPath('data.0.can_manage', true);

        // A parent hands in; the teacher sees it and returns it.
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed Raza'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed Raza']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $parent = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $pt = $parent->createToken('p')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($pt)->postJson("/api/v1/portal/children/{$this->students['Ahmed Raza']}/homework/{$hw->id}/submission", ['body' => 'My answer'])->assertCreated();

        $this->asTeacher()->getJson('/api/v1/teacher/home')->assertJsonPath('hand_ins_waiting', 1);
        $check = $this->asTeacher()->getJson("/api/v1/teacher/homework/{$hw->id}/check")->assertOk()->assertJsonPath('submissionCounts.waiting', 1)->json();
        $ahmed = collect($check['students'])->firstWhere('name', 'Ahmed Raza');
        $this->assertSame('My answer', $ahmed['submission']['body']);
        $this->asTeacher()->postJson("/api/v1/teacher/submissions/{$ahmed['submission']['id']}/review", ['action' => 'return'])->assertUnprocessable()->assertJsonValidationErrors('feedback');
        $this->asTeacher()->postJson("/api/v1/teacher/submissions/{$ahmed['submission']['id']}/review", ['action' => 'return', 'feedback' => 'Use full stops'])->assertOk()->assertJsonPath('submission.status', 'returned');

        // Done/late marks for students who did it in the notebook.
        $sara = $this->students['Sara Ali'];
        $this->asTeacher()->postJson("/api/v1/teacher/homework/{$hw->id}/check", ['checks' => [$sara => ['status' => 'done']]])->assertOk()->assertJsonPath('saved', 1);
        $this->asTeacher()->getJson("/api/v1/teacher/homework/{$hw->id}/check")->assertJsonPath('students.1.status', 'done');

        // Accountants cannot use the teacher screens for homework.
        $acc = $this->makeStaff($this->school, 'accountant')->createToken('a')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($acc)->getJson('/api/v1/teacher/homework')->assertForbidden();
    }
}
