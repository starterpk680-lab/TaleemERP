<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Events\StudentsMarkedAbsent;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Attendance\AttendanceEdit;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    private Section $b;

    /** @var list<int> */
    private array $students = [];

    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Karachi')); // a Wednesday
        $this->day = '2026-12-09';
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$this->a, $this->b] = $this->inTenant(function () {
            $c = SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail();

            return [$c->sections()->where('name', 'A')->firstOrFail(), $c->sections()->where('name', 'B')->firstOrFail()];
        });
        foreach (['Ahmed', 'Bilal', 'Fatima'] as $i => $name) {
            $this->post($this->url('students'), [
                'name' => $name, 'gender' => $name === 'Fatima' ? 'female' : 'male', 'admission_date' => '2026-04-05',
                'session_id' => $this->currentSession()->id, 'section_id' => $this->a->id,
                'father' => ['name' => "Father {$name}", 'phone' => '0300 111000'.$i], 'mother' => ['name' => "Mother {$name}"],
            ])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->orderBy('id')->pluck('id')->all());
    }

    private function url(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function currentSession(): AcademicSession
    {
        return $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
    }

    private function marks(array $statuses): array
    {
        return array_combine($this->students, array_map(fn ($s) => ['status' => $s], $statuses));
    }

    private function teacher(?Section $classTeacherOf = null): User
    {
        $user = $this->makeStaff($this->school, 'teacher');
        $this->inTenant(function () use ($user, $classTeacherOf) {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-'.$user->id, 'name' => $user->name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $user->id, 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]);
            $e->save();
            $classTeacherOf?->update(['class_teacher_id' => $e->id]);
        });

        return $user;
    }

    public function test_marking_saves_counts_and_shows_on_overview(): void
    {
        $this->get($this->url("attendance/sections/{$this->a->id}?date={$this->day}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('tenant/attendance/take')->has('students', 3)->where('sheet', null)->where('can.mark', true));

        // Everyone must be marked.
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => array_slice($this->marks(['present', 'absent', 'late']), 0, 2, true)])->assertSessionHasErrors('marks');

        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'absent', 'late'])])->assertSessionHasNoErrors();
        $sheet = $this->inTenant(fn () => AttendanceSheet::query()->firstOrFail());
        $this->assertSame([1, 1, 1, 0], [$sheet->present, $sheet->absent, $sheet->late, $sheet->leave]);
        // Read-only after saving (default), with 10 minutes to fix a typing mistake.
        $this->inTenant(fn () => $this->assertFalse($sheet->isLocked()));
        $this->travel(11)->minutes();
        $this->inTenant(fn () => $this->assertTrue($sheet->fresh()->isLocked()));
        $this->assertSame(66.7, $sheet->percent());

        $this->get($this->url("attendance?date={$this->day}"))->assertInertia(fn (Assert $p) => $p
            ->where('summary.taken', 1)->where('summary.sections', 2)->where('rows.0.sheet.absent', 1)->where('rows.1.sheet', null));
    }

    public function test_future_dates_outside_session_and_foreign_students_are_rejected(): void
    {
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasErrors('date');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-03-20', 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasErrors('date');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => [...$this->marks(['present', 'present', 'present']), 999999 => ['status' => 'present']]])->assertSessionHasErrors('marks');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'here'])])->assertSessionHasErrors('marks.'.$this->students[2].'.status');

        // "Late" can be switched off.
        $this->put($this->url('settings/attendance'), ['allow_late' => false, 'notify_absent' => false])->assertSessionHasNoErrors();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'late', 'present'])])->assertSessionHasErrors('marks');
    }

    public function test_today_follows_pakistan_time_not_utc(): void
    {
        // 02:00 on 10 Dec in Karachi is still 9 Dec in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 02:00:00', 'Asia/Karachi'));
        $this->assertSame('2026-12-10', LocalDate::today()->toDateString());
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasNoErrors();
    }

    public function test_locked_sheet_teacher_blocked_and_admin_edit_needs_reason_and_is_audited(): void
    {
        $teacher = $this->teacher($this->a);
        $this->actingAs($teacher)->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasNoErrors();

        // Within 10 minutes the teacher can still fix a mistake; after that, not.
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasNoErrors();
        $this->travel(11)->minutes();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'absent', 'present'])])->assertSessionHasErrors('marks');
        $this->get($this->url("attendance/sections/{$this->a->id}?date={$this->day}"))->assertInertia(fn (Assert $p) => $p->where('can.mark', false)->where('sheet.locked', true));

        // The owner can, with a reason.
        $this->actingAs($this->owner)->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'absent', 'present'])])->assertSessionHasErrors('reason');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'absent', 'present']), 'reason' => 'Bilal left early, was marked by mistake'])->assertSessionHasNoErrors();

        $this->inTenant(function () {
            $edit = AttendanceEdit::query()->sole();
            $this->assertSame([$this->students[1], 'present', 'absent', $this->owner->id], [$edit->student_id, $edit->from_status, $edit->to_status, $edit->user_id]);
            $this->assertSame(1, AttendanceSheet::query()->sole()->absent);
        });
        $this->get($this->url("attendance/sections/{$this->a->id}?date={$this->day}"))->assertInertia(fn (Assert $p) => $p->has('edits', 1));

        // With locking off, a teacher's new sheet stays editable.
        $this->put($this->url('settings/locking'), ['student_attendance' => 'open', 'staff_attendance' => 'open', 'exam_marks' => 'open', 'homework' => 'open', 'diary' => 'open'])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-08', 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-08', 'marks' => $this->marks(['absent', 'present', 'present'])])->assertSessionHasNoErrors();
        $this->school->refresh();
        $this->inTenant(fn () => $this->assertFalse(AttendanceSheet::query()->whereDate('date', '2026-12-08')->sole()->isLocked()));
    }

    public function test_teachers_only_mark_their_own_sections(): void
    {
        $teacher = $this->teacher($this->b); // class teacher of B, not A
        $this->actingAs($teacher)->get($this->url("attendance?date={$this->day}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('mineOnly', true)->has('rows', 1)->where('rows.0.section_id', $this->b->id));
        $this->get($this->url("attendance/sections/{$this->a->id}?date={$this->day}"))->assertForbidden();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'present'])])->assertForbidden();

        // A subject teacher of the class may mark its sections.
        $this->actingAs($this->owner);
        $this->inTenant(function () use ($teacher) {
            $subject = Subject::query()->create(['name' => 'English', 'code' => 'ENG']);
            ClassSubject::query()->create(['session_id' => AcademicSession::query()->value('id'), 'class_id' => $this->a->class_id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->employee->id]);
        });
        $this->actingAs($teacher->fresh())->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'present'])])->assertSessionHasNoErrors();

        // Principal role marks everything.
        $principal = $this->makeStaff($this->school, 'principal');
        $this->actingAs($principal)->get($this->url("attendance/sections/{$this->b->id}?date={$this->day}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.mark', true));
    }

    public function test_context_shows_previous_days_and_absence_streak(): void
    {
        foreach (['2026-12-05', '2026-12-07', '2026-12-08'] as $d) { // Sat, Mon, Tue
            $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $d, 'marks' => $this->marks(['present', 'absent', $d === '2026-12-05' ? 'absent' : 'present'])])->assertSessionHasNoErrors();
        }
        $this->get($this->url("attendance/sections/{$this->a->id}?date={$this->day}"))->assertInertia(fn (Assert $p) => $p
            ->where('recentDays', ['2026-12-05', '2026-12-07', '2026-12-08'])
            ->where('students.1.streak', 3)->where('students.1.month_absent', 3)
            ->where('students.2.streak', 0)->where('students.2.recent.2026-12-05', 'absent'));
    }

    public function test_absent_hook_fires_only_when_enabled_and_same_day(): void
    {
        Event::fake([StudentsMarkedAbsent::class]);
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'absent', 'present'])]);
        Event::assertNotDispatched(StudentsMarkedAbsent::class);

        $this->put($this->url('settings/attendance'), ['allow_late' => true, 'notify_absent' => true])->assertSessionHasNoErrors();
        $this->post($this->url("attendance/sections/{$this->b->id}"), ['date' => '2026-12-08', 'marks' => []]); // no students in B
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-08', 'marks' => $this->marks(['absent', 'present', 'present'])])->assertSessionHasNoErrors();
        Event::assertNotDispatched(StudentsMarkedAbsent::class); // not today

        $this->inTenant(fn () => AttendanceSheet::query()->delete());
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['absent', 'present', 'absent'])])->assertSessionHasNoErrors();
        Event::assertDispatched(StudentsMarkedAbsent::class, fn ($e) => $e->studentIds === [$this->students[0], $this->students[2]]);
    }

    public function test_staff_attendance_with_times(): void
    {
        $emp = $this->inTenant(fn () => tap((new Employee)->forceFill(['employee_no' => 'EMP-1', 'name' => 'Sana Teacher', 'is_teacher' => true, 'status' => 'active', 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]))->save());
        $this->get($this->url("attendance/staff?date={$this->day}"))->assertOk()->assertInertia(fn (Assert $p) => $p->has('staff', 1)->where('marked', false));

        $this->post($this->url('attendance/staff'), ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'present', 'check_in' => '08:00', 'check_out' => '07:00']]])->assertSessionHasErrors("rows.{$emp->id}.check_out");
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-11', 'rows' => [$emp->id => ['status' => 'present']]])->assertSessionHasErrors('date');
        $this->post($this->url('attendance/staff'), ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'late', 'check_in' => '08:25', 'check_out' => '13:30']]])->assertSessionHasNoErrors();
        $this->post($this->url('attendance/staff'), ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'present']]])->assertSessionHasNoErrors(); // correction
        $this->inTenant(fn () => $this->assertSame('present', StaffAttendance::query()->sole()->status));

        $this->actingAs($this->teacher())->post($this->url('attendance/staff'), ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'absent']]])->assertForbidden();
    }

    public function test_staff_attendance_from_the_app(): void
    {
        $emp = $this->inTenant(fn () => tap((new Employee)->forceFill(['employee_no' => 'EMP-1', 'name' => 'Sana Teacher', 'is_teacher' => true, 'status' => 'active', 'branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->value('branch_id')]))->save());
        $token = $this->owner->createToken('phone')->plainTextToken;

        $this->withToken($token)->getJson("/api/v1/admin/staff-attendance?date={$this->day}")->assertOk()
            ->assertJsonPath('staff.0.name', 'Sana Teacher')->assertJsonPath('marked', false)->assertJsonPath('canMark', true)->assertJsonPath('statuses.present', 'Present');
        $this->withToken($token)->postJson('/api/v1/admin/staff-attendance', ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'present', 'check_in' => '08:00', 'check_out' => '07:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors("rows.{$emp->id}.check_out");
        $this->withToken($token)->postJson('/api/v1/admin/staff-attendance', ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'late', 'check_in' => '08:25']]], ['Idempotency-Key' => 'staff-att-0001'])
            ->assertOk()->assertJsonPath('present', 1)->assertJsonPath('total', 1);
        $this->withToken($token)->getJson("/api/v1/admin/staff-attendance?date={$this->day}")->assertJsonPath('marked', true)->assertJsonPath('staff.0.status', 'late')->assertJsonPath('staff.0.check_in', '08:25');

        $t = $this->teacher()->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($t)->postJson('/api/v1/admin/staff-attendance', ['date' => $this->day, 'rows' => [$emp->id => ['status' => 'absent']]])->assertForbidden();
    }

    public function test_reports_register_print_and_exports(): void
    {
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-08', 'marks' => $this->marks(['present', 'absent', 'leave'])]);
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'late'])]);

        $this->get($this->url("attendance/reports?tab=daily&date={$this->day}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('data.sections.0.percent', 100)->has('data.absentees', 0));
        $this->get($this->url('attendance/reports?tab=daily&date=2026-12-08'))->assertInertia(fn (Assert $p) => $p->has('data.absentees', 2)->where('data.absentees.0.status', 'absent')->where('data.absentees.0.phone', '0300-1110001'));

        $this->get($this->url("attendance/reports?tab=register&section={$this->a->id}&month=2026-12"))->assertInertia(fn (Assert $p) => $p
            ->where('data.daysTaken', 2)->has('data.days', 31)->where('data.rows.1.marks.2026-12-08', 'absent')->where('data.rows.1.percent', 50)->where('data.rows.2.percent', 50));
        $this->get($this->url("attendance/reports/print?section={$this->a->id}&month=2026-12"))->assertOk()->assertSee('Attendance register')->assertSee('Bilal');
        $csv = $this->get($this->url("attendance/reports?tab=register&section={$this->a->id}&month=2026-12&export=csv"))->assertOk()->streamedContent();
        $this->assertStringContainsString('Bilal', $csv);
        $this->assertStringContainsString(',A,', $csv);

        $this->get($this->url('attendance/reports?tab=students&from=2026-12-01&to=2026-12-09&below=75'))->assertInertia(fn (Assert $p) => $p->has('data.rows', 2));
        $this->get($this->url('attendance/reports?tab=sections&from=2026-12-01&to=2026-12-09'))->assertInertia(fn (Assert $p) => $p->where('data.rows.0.days', 2)->where('data.rows.0.percent', 66.7));
        $this->get($this->url('attendance/reports?tab=staff&month=2026-12'))->assertOk();
        $this->get($this->url('attendance/reports?tab=students&export=xlsx'))->assertOk()->assertHeader('content-disposition');

        // Profile tab and dashboard.
        $this->get($this->url("students/{$this->students[1]}"))->assertInertia(fn (Assert $p) => $p->where('attendance.totals.absent', 1)->where('attendance.totals.percent', 50)->has('attendance.months', 1));
        $this->get($this->url('dashboard'))->assertInertia(fn (Assert $p) => $p->where('attendanceToday.taken', 1)->where('attendanceToday.sections', 1)->where('attendanceToday.percent', 100));

        // Teachers have no report access.
        $this->actingAs($this->teacher())->get($this->url('attendance/reports'))->assertForbidden();
    }

    public function test_isolation_between_institutions_and_branches(): void
    {
        [, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner)->get("/app/other/attendance/sections/{$this->a->id}")->assertNotFound();
        $this->post("/app/other/attendance/sections/{$this->a->id}", ['date' => $this->day, 'marks' => $this->marks(['present', 'present', 'present'])])->assertNotFound();

        // Another branch of the same institution.
        $this->actingAs($this->owner);
        $branch = $this->inTenant(fn () => Branch::query()->create(['name' => 'City Campus', 'code' => 'CITY', 'status' => 'active']));
        $this->owner->branches()->syncWithoutDetaching([$branch->id]);
        $this->post($this->url('branch'), ['branch_id' => $branch->id]);
        $this->get($this->url("attendance/sections/{$this->a->id}"))->assertNotFound();
        $this->get($this->url('attendance'))->assertInertia(fn (Assert $p) => $p->has('rows', 0));
        $this->inTenant(fn () => $this->assertSame(0, StudentAttendance::query()->count()));
    }
}
