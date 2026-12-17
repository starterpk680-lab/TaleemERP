<?php

namespace Tests\Feature;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Employee;
use App\Models\Extras\Event;
use App\Models\Hr\LeaveApplication;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Payslip;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Attendance\AutoAbsent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AutoAbsentTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    private Section $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Karachi')); // Monday
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        [$this->a, $this->b] = $this->inTenant(function () {
            $c = SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail();

            return [$c->sections()->where('name', 'A')->firstOrFail(), $c->sections()->where('name', 'B')->firstOrFail()];
        });
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach (['Ahmed' => $this->a, 'Bilal' => $this->a, 'Fatima' => $this->b] as $name => $section) {
            $this->post($this->url('students'), [
                'name' => $name, 'gender' => $name === 'Fatima' ? 'female' : 'male', 'admission_date' => '2026-04-05',
                'session_id' => $session->id, 'section_id' => $section->id,
                'father' => ['name' => "Father {$name}", 'phone' => '0300 11100'.strlen($name).'1'], 'mother' => ['name' => "Mother {$name}"],
            ])->assertSessionHasNoErrors();
        }
        foreach (['Sana Malik' => '0300 1234567', 'Usman Ali' => '0300 1234568', 'New Joiner' => '0300 1234569'] as $name => $phone) {
            $this->post($this->url('staff'), ['name' => $name, 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'phone' => $phone,
                'joining_date' => '2025-01-01'])->assertSessionHasNoErrors();
        }
        // Joins later this month.
        $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->where('name', 'New Joiner')->update(['joining_date' => '2026-12-10']));
    }

    public function test_unmarked_students_and_staff_become_absent_after_the_chosen_time(): void
    {
        $this->settings(['auto_absent_students' => true, 'auto_absent_staff' => true, 'auto_absent_at' => '18:00'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-07', $this->cfg()['auto_absent_since']);

        // Section A's register and Sana's attendance were taken; the rest was forgotten.
        $ahmed = $this->student('Ahmed');
        $bilal = $this->student('Bilal');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-07', 'marks' => [$ahmed => ['status' => 'present'], $bilal => ['status' => 'late']]]);
        $sana = $this->employee('Sana Malik');
        $this->post($this->url('attendance/staff'), ['date' => '2026-12-07', 'rows' => [$sana => ['status' => 'present']]])->assertSessionHasNoErrors();

        // Before the time: nothing happens.
        $this->assertSame(0, AutoAbsent::runDue(CarbonImmutable::parse('2026-12-07 17:59', 'Asia/Karachi')));

        $this->travelTo(CarbonImmutable::parse('2026-12-07 18:05', 'Asia/Karachi'));
        $marked = AutoAbsent::runDue();
        $this->assertSame(2, $marked); // Fatima (section B) + Usman; not the new joiner, not Sana

        $this->inTenant(function () use ($ahmed, $sana) {
            $fatima = Student::query()->withoutGlobalScope('branch')->where('name', 'Fatima')->value('id');
            $row = StudentAttendance::query()->where('student_id', $fatima)->whereDate('date', '2026-12-07')->firstOrFail();
            $this->assertSame('absent', $row->status);
            $this->assertSame(AutoAbsent::REMARK, $row->remark);
            $sheet = AttendanceSheet::query()->withoutGlobalScope('branch')->where('section_id', $this->b->id)->firstOrFail();
            $this->assertSame(1, $sheet->absent);
            $this->assertNull($sheet->taken_by);
            // Section A as the teacher marked it.
            $this->assertSame('present', StudentAttendance::query()->where('student_id', $ahmed)->value('status'));

            $usman = Employee::query()->withoutGlobalScope('branch')->where('name', 'Usman Ali')->value('id');
            $this->assertSame('absent', StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $usman)->value('status'));
            $this->assertSame('present', StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $sana)->value('status'));
            $joiner = Employee::query()->withoutGlobalScope('branch')->where('name', 'New Joiner')->value('id');
            $this->assertFalse(StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $joiner)->exists());
        });

        // Running again changes nothing; the marks can still be corrected (locked → with a reason).
        $this->assertSame(0, AutoAbsent::runDue());
        $fatima = $this->student('Fatima');
        $this->post($this->url("attendance/sections/{$this->b->id}"), ['date' => '2026-12-07', 'marks' => [$fatima => ['status' => 'present']], 'reason' => 'Was in the sick room'])->assertSessionHasNoErrors();
        $this->assertSame('present', $this->inTenant(fn () => StudentAttendance::query()->where('student_id', $fatima)->value('status')));
    }

    public function test_holidays_days_off_leave_and_days_before_switching_on_are_skipped(): void
    {
        // Switched on on Wednesday: Monday/Tuesday stay unmarked.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 08:00:00', 'Asia/Karachi'));
        $this->settings(['auto_absent_students' => true, 'auto_absent_staff' => true, 'auto_absent_at' => '18:00'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => Event::query()->create(['title' => 'Quaid Day', 'type' => 'holiday', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-10', 'audience' => 'everyone', 'created_by' => $this->owner->id]));

        // Sana has approved leave on Friday (inserted directly; the leave screens also mark the days).
        $this->inTenant(function () {
            $type = LeaveType::query()->firstOrCreate(['name' => 'Casual leave'], ['days_per_year' => 10, 'is_paid' => true, 'is_active' => true]);
            LeaveApplication::query()->create(['employee_id' => Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Malik')->value('id'), 'leave_type_id' => $type->id,
                'from_date' => '2026-12-11', 'to_date' => '2026-12-11', 'days' => 1, 'reason' => 'Family', 'status' => 'approved']);
        });

        // Sunday 13 Dec evening: Wed, Thu (holiday), Fri, Sat are due; Sunday is a day off.
        $this->travelTo(CarbonImmutable::parse('2026-12-13 19:00:00', 'Asia/Karachi'));
        AutoAbsent::runDue();

        $this->inTenant(function () {
            $days = StudentAttendance::query()->distinct()->orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->all();
            $this->assertSame(['2026-12-09', '2026-12-11', '2026-12-12'], $days);
            $this->assertSame(['2026-12-09', '2026-12-11', '2026-12-12'], StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', Employee::query()->withoutGlobalScope('branch')->where('name', 'Usman Ali')->value('id'))->orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->all());
            $this->assertSame(['2026-12-09', '2026-12-12'], StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Malik')->value('id'))->orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->all());
            // The new joiner only from 10 Dec (and not on the holiday).
            $this->assertSame(['2026-12-11', '2026-12-12'], StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', Employee::query()->withoutGlobalScope('branch')->where('name', 'New Joiner')->value('id'))->orderBy('date')->pluck('date')->map(fn ($d) => $d->toDateString())->all());
        });
    }

    public function test_absent_staff_days_are_deducted_from_salary(): void
    {
        $this->settings(['auto_absent_staff' => true, 'auto_absent_at' => '18:00'])->assertSessionHasNoErrors();
        $usman = $this->employee('Usman Ali');
        $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->whereKey($usman)->update(['basic_salary' => 31000]));
        $this->travelTo(CarbonImmutable::parse('2026-12-07 18:30', 'Asia/Karachi'));
        AutoAbsent::runDue();

        $this->post($this->url('payroll'), ['period' => '2026-12'])->assertSessionHasNoErrors();
        $slip = $this->inTenant(fn () => Payslip::query()->where('employee_id', $usman)->firstOrFail());
        $this->assertSame(1.0, (float) $slip->attendance['deduct_days']);
        $this->assertSame(1000.0, (float) $slip->absent_deduction); // 31,000 ÷ 31 days
    }

    public function test_only_the_school_admin_changes_attendance_rules(): void
    {
        $principal = $this->makeStaff($this->school, 'principal');
        $this->actingAs($principal)->put($this->url('settings/attendance'), ['lock_after_submit' => false, 'allow_late' => true, 'notify_absent' => false])->assertForbidden();

        // Even someone given "Edit institution settings" needs "Change attendance rules" too.
        $this->inTenant(function () use ($principal) {
            $perm = Permission::query()->where('name', 'settings.edit')->value('id');
            $role = $principal->roles()->first();
            DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $perm]);
        });
        $this->app['auth']->forgetGuards();
        $principal = $principal->fresh();
        $this->actingAs($principal)->put($this->url('settings/attendance'), ['lock_after_submit' => false, 'allow_late' => true, 'notify_absent' => false, 'auto_absent_staff' => true])->assertForbidden();
        $this->actingAs($principal)->put($this->url('settings/receipts'), $this->inTenant(fn () => app(InstitutionSettings::class)->all($this->school)['receipts']))->assertSessionHasNoErrors();
        $this->assertFalse($this->cfg()['auto_absent_staff']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->get($this->url('settings'))->assertInertia(fn ($p) => $p->where('canEditAttendance', true));
    }

    private function settings(array $values): TestResponse
    {
        return $this->put($this->url('settings/attendance'), ['lock_after_submit' => true, 'allow_late' => true, 'notify_absent' => false, 'mode' => 'daily', ...$values]);
    }

    private function cfg(): array
    {
        return app(InstitutionSettings::class)->all($this->school->fresh())['attendance'];
    }

    private function student(string $name): int
    {
        return $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->where('name', $name)->value('id'));
    }

    private function employee(string $name): int
    {
        return $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->where('name', $name)->value('id'));
    }

    private function url(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }
}
