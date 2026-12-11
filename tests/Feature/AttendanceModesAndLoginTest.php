<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StudentAttendance;
use App\Models\Employee;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceModesAndLoginTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    /** @var array<string, int> */
    private array $students = [];

    /** @var array<int, int> period number => id */
    private array $periods = [];

    private User $mathsTeacher;

    private User $englishTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi')); // Thursday
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        foreach ([['Ahmed', '0300 1110001', '35202-1111111-1'], ['Sara', '0300 1110001', '35202-1111111-1'], ['Zain', '0300 1110001', '35202-1111111-1'], ['Bilal', '0321 2220002', null]] as [$name, $phone, $cnic]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => $name === 'Sara' ? 'female' : 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $this->a->id,
                'father' => ['name' => "Father {$name}", 'phone' => $phone, 'cnic' => $cnic], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        // Timetable: period 1 Maths, period 2 English on Thursdays.
        $this->mathsTeacher = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $this->englishTeacher = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $this->inTenant(function () use ($session) {
            $branch = $this->school->mainBranch()->id;
            foreach ([1 => ['08:00', '08:40'], 2 => ['08:40', '09:20']] as $n => [$s, $e]) {
                $p = new Period(['name' => "Period {$n}", 'starts_at' => $s, 'ends_at' => $e, 'sort_order' => $n, 'is_break' => false]);
                $p->forceFill(['branch_id' => $branch])->save();
                $this->periods[$n] = $p->id;
            }
            foreach ([[$this->mathsTeacher, 'Maths', 1], [$this->englishTeacher, 'English', 2]] as [$u, $sub, $n]) {
                $emp = (new Employee)->forceFill(['employee_no' => 'EMP-'.$u->id, 'name' => $u->name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $u->id, 'branch_id' => $branch]);
                $emp->save();
                $subject = Subject::query()->create(['name' => $sub, 'code' => strtoupper(substr($sub, 0, 3)), 'type' => 'theory']);
                TimetableEntry::query()->create(['session_id' => $session->id, 'section_id' => $this->a->id, 'day_of_week' => 4, 'period_id' => $this->periods[$n], 'subject_id' => $subject->id, 'teacher_id' => $emp->id]);
            }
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

    private function mode(string $mode): void
    {
        $this->actingAs($this->owner)->put($this->url('settings/attendance'), ['lock_after_submit' => true, 'allow_late' => true, 'notify_absent' => false, 'mode' => $mode])->assertSessionHasNoErrors();
    }

    private function marks(array $map): array
    {
        return collect($this->students)->mapWithKeys(fn ($id, $name) => [$id => $map[$name] ?? 'present'])->all();
    }

    private function daily(string $name): ?string
    {
        return $this->inTenant(fn () => StudentAttendance::query()->where('student_id', $this->students[$name])->whereDate('date', '2026-12-10')->value('status'));
    }

    public function test_period_mode_teachers_mark_own_periods_and_daily_register_follows(): void
    {
        $this->mode('period');
        $p1 = "attendance/periods/{$this->a->id}/{$this->periods[1]}";
        $p2 = "attendance/periods/{$this->a->id}/{$this->periods[2]}";

        $this->actingAs($this->mathsTeacher)->get($this->url('attendance/periods'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('slots', 1)->where('slots.0.subject', 'Maths')->where('slots.0.marked', null));
        $this->post($this->url($p2), ['date' => '2026-12-10', 'marks' => $this->marks([])])->assertForbidden(); // not my period
        $this->post($this->url($p1), ['date' => '2026-12-10', 'marks' => $this->marks(['Ahmed' => 'absent', 'Bilal' => 'leave'])])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['absent', 'present', 'leave'], [$this->daily('Ahmed'), $this->daily('Sara'), $this->daily('Bilal')]);

        // Ahmed arrives for period 2: the day's register now shows him present.
        $this->actingAs($this->englishTeacher)->post($this->url($p2), ['date' => '2026-12-10', 'marks' => $this->marks(['Bilal' => 'leave'])])->assertSessionHasNoErrors();
        $this->assertSame(['present', 'leave'], [$this->daily('Ahmed'), $this->daily('Bilal')]);
        $sheet = $this->inTenant(fn () => AttendanceSheet::query()->firstOrFail());
        $this->assertSame([3, 0, 1], [$sheet->present, $sheet->absent, $sheet->leave]);

        // The daily register cannot be marked by hand in this mode.
        $this->actingAs($this->owner)->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => collect($this->marks([]))->map(fn ($s) => ['status' => $s])->all()])->assertSessionHasErrors('marks');
        // Teachers cannot change yesterday's periods.
        $this->actingAs($this->mathsTeacher)->post($this->url($p1), ['date' => '2026-12-03', 'marks' => $this->marks([])])->assertSessionHasErrors('date');
    }

    public function test_both_mode_shows_students_who_missed_a_class(): void
    {
        $this->mode('both');
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => collect($this->marks(['Bilal' => 'absent']))->map(fn ($s) => ['status' => $s])->all()])->assertSessionHasNoErrors();
        // Period page suggests the register's absences.
        $this->actingAs($this->englishTeacher)->get($this->url("attendance/periods/{$this->a->id}/{$this->periods[2]}"))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->component('tenant/attendance/period-take')->where('students', fn ($s) => collect($s)->firstWhere('name', 'Bilal')['daily'] === 'absent'));
        $this->post($this->url("attendance/periods/{$this->a->id}/{$this->periods[2]}"), ['date' => '2026-12-10', 'marks' => $this->marks(['Bilal' => 'absent', 'Sara' => 'absent'])])->assertSessionHasNoErrors();
        $this->assertSame('present', $this->daily('Sara'), 'daily register stays as the class teacher marked it');

        $this->actingAs($this->owner)->get($this->url('attendance/periods?tab=missed&from=2026-12-10&to=2026-12-10'))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->has('missed', 1)->where('missed.0.student', 'Sara')->where('missed.0.subject', 'English'));
        $this->get($this->url("attendance/periods?tab=register&section={$this->a->id}&date=2026-12-10"))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->has('register.periods', 1)->has('register.students', 4));

        // Parent sees missed classes in the portal.
        $parent = $this->parentLogin('Sara');
        $this->actingAs($parent)->get($this->url("portal/attendance?child={$this->students['Sara']}"))->assertOk()->assertInertia(fn (Assert $a) => $a->has('missedPeriods', 1)->where('missedPeriods.0.subject', 'English'));
    }

    public function test_daily_mode_rejects_period_marking(): void
    {
        $this->actingAs($this->mathsTeacher)->post($this->url("attendance/periods/{$this->a->id}/{$this->periods[1]}"), ['date' => '2026-12-10', 'marks' => $this->marks([])])->assertStatus(422);
        $this->get($this->url('attendance/periods'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('mode', 'daily'));
    }

    private function parentLogin(string $name): User
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students[$name])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students[$name]}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $u = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $u->forceFill(['must_change_password' => false, 'password' => 'secret-pass'])->save();

        return $u;
    }

    public function test_parent_signs_in_with_mobile_in_any_format_or_cnic_and_sees_all_children(): void
    {
        $this->parentLogin('Ahmed');
        auth()->logout();
        foreach (['0300-1110001', '03001110001', '+92 300 1110001', '923001110001', '35202-1111111-1', '3520211111111'] as $login) {
            $this->post($this->url('login'), ['login' => $login, 'password' => 'secret-pass'])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertAuthenticated();
            auth()->logout();
        }
        $this->post($this->url('login'), ['login' => '35202-9999999-1', 'password' => 'secret-pass'])->assertSessionHasErrors('login');

        // All three children at a glance.
        $parent = User::query()->where('user_type', User::TYPE_PARENT)->firstOrFail();
        $this->actingAs($parent)->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('family', 3)->has('portal.children', 3));
    }

    public function test_parent_without_mobile_gets_a_cnic_login(): void
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed'])->guardians->firstWhere('relation', 'mother'));
        $this->inTenant(fn () => Guardian::query()->whereKey($g->id)->update(['phone' => null, 'cnic' => '3520277777771']));
        $this->post($this->url("students/{$this->students['Ahmed']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $u = User::query()->where('username', '3520277777771')->firstOrFail();
        $u->forceFill(['must_change_password' => false, 'password' => 'mother-pass'])->save();
        auth()->logout();
        $this->post($this->url('login'), ['login' => '35202-7777777-1', 'password' => 'mother-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    /** Phase 9: period attendance from the app (same checks as the website). */
    public function test_period_attendance_from_the_app(): void
    {
        $this->mode('period');
        $token = $this->mathsTeacher->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $api = fn () => $this->flushHeaders()->withToken($token);
        $home = $api()->getJson('/api/v1/teacher/home')->assertOk()->json('periods');
        $this->assertSame([$this->periods[1], false], [$home[0]['period_id'], $home[0]['taken']]);
        $sheet = $api()->getJson("/api/v1/teacher/periods/{$this->a->id}/{$this->periods[1]}?date=2026-12-10")->assertOk()->assertJsonPath('canMark', true)->assertJsonCount(4, 'students')->json();
        $this->assertSame('Maths', $sheet['period']['subject']);
        $api()->withHeader('Idempotency-Key', 'period-1-0001')->postJson("/api/v1/teacher/periods/{$this->a->id}/{$this->periods[1]}", ['date' => '2026-12-10', 'marks' => $this->marks(['Bilal' => 'absent'])])
            ->assertOk()->assertJsonPath('absent', 1);
        $this->assertTrue($api()->getJson('/api/v1/teacher/home')->json('periods.0.taken'));
        // Not this teacher's period.
        $api()->postJson("/api/v1/teacher/periods/{$this->a->id}/{$this->periods[2]}", ['date' => '2026-12-10', 'marks' => $this->marks([])])->assertForbidden();
    }
}
