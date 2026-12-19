<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Communication\UserNotification;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamPaper;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortalTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        // Ahmed & Sara are siblings; Bilal is another family.
        foreach ([['Ahmed', '0300 1110001'], ['Sara', '0300 1110001'], ['Bilal', '0321 2220002']] as [$name, $phone]) {
            $this->post($this->url('students'), ['name' => $name, 'gender' => $name === 'Sara' ? 'female' : 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $this->a->id, 'father' => ['name' => "Father {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother {$name}"]])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    /** Parent login created through the real screen (no role attached). */
    private function parentOf(string $name): User
    {
        $g = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students[$name])->primaryGuardian());
        $this->post($this->url("students/{$this->students[$name]}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();

        $user = User::query()->findOrFail($this->inTenant(fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $user->forceFill(['must_change_password' => false])->save(); // first-login password change is covered elsewhere

        return $user;
    }

    public function test_parent_login_sees_only_own_children_and_can_switch(): void
    {
        $parent = $this->parentOf('Ahmed');
        $this->actingAs($parent);
        $this->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->component('portal/home')->has('portal.children', 2)->where('portal.child.name', fn ($n) => in_array($n, ['Ahmed', 'Sara'], true)));
        $this->get($this->url("portal/profile?child={$this->students['Sara']}"))->assertOk()->assertInertia(fn (Assert $a) => $a->where('profile.name', 'Sara'));
        // The choice is remembered.
        $this->get($this->url('portal/attendance'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('portal.child.name', 'Sara'));
        // Another family's child is never reachable.
        $this->get($this->url("portal/profile?child={$this->students['Bilal']}"))->assertNotFound();
        $this->get($this->url("portal/results?child={$this->students['Bilal']}"))->assertNotFound();
        // Staff pages stay closed.
        $this->get($this->url('dashboard'))->assertForbidden();
        $this->get($this->url('students'))->assertForbidden();
        $this->get($this->url("students/{$this->students['Ahmed']}"))->assertForbidden();
    }

    public function test_student_login_sees_only_self(): void
    {
        $this->post($this->url("students/{$this->students['Bilal']}/login"))->assertSessionHasNoErrors();
        $user = User::query()->where('user_type', User::TYPE_STUDENT)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user)->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('portal.children', 1)->where('portal.child.name', 'Bilal'));
        $this->get($this->url("portal/fees?child={$this->students['Ahmed']}"))->assertNotFound();
    }

    public function test_attendance_timetable_and_homework_pages(): void
    {
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-09', 'marks' => [$this->students['Ahmed'] => ['status' => 'absent'], $this->students['Sara'] => ['status' => 'present'], $this->students['Bilal'] => ['status' => 'present']]])->assertSessionHasNoErrors();
        $this->post($this->url('homework'), ['class_id' => $this->a->class_id, 'title' => 'Read chapter 2', 'assigned_on' => '2026-12-10', 'due_on' => '2026-12-11'])->assertSessionHasNoErrors();
        $parent = $this->parentOf('Ahmed');
        $this->actingAs($parent);
        $this->get($this->url("portal/attendance?child={$this->students['Ahmed']}&month=2026-12"))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->component('portal/attendance')->where('days.2026-12-09.status', 'absent')->where('monthTotals.absent', 1));
        $this->get($this->url('portal/homework'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('upcoming', 1)->where('upcoming.0.title', 'Read chapter 2'));
        $this->get($this->url('portal/timetable'))->assertOk()->assertInertia(fn (Assert $a) => $a->component('portal/timetable')->has('entries', 0));
        $this->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('summary.attendance.absent', 1)->has('homework', 1));
    }

    public function test_results_only_when_published_and_report_card_download(): void
    {
        $sub = $this->inTenant(fn () => Subject::query()->create(['name' => 'Maths', 'code' => 'M', 'type' => 'theory']));
        $this->post($this->url('exams'), ['session_id' => $this->inTenant(fn () => AcademicSession::query()->value('id')), 'name' => 'Term 1', 'type' => 'term'])->assertSessionHasNoErrors();
        $exam = $this->inTenant(fn () => Exam::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->post($this->url("exams/{$exam->id}/papers"), ['class_id' => $this->a->class_id, 'subject_id' => $sub->id, 'total_marks' => 50])->assertSessionHasNoErrors();
        $paper = $this->inTenant(fn () => ExamPaper::query()->firstOrFail());
        $this->postJson($this->url("exams/{$exam->id}/papers/{$paper->id}/marks"), ['entries' => collect($this->students)->values()->map(fn ($id, $i) => ['student_id' => $id, 'marks' => 30 + $i * 5])->all()])->assertOk();
        $this->post($this->url("exams/{$exam->id}/results/calculate"))->assertSessionHasNoErrors();

        $parent = $this->parentOf('Ahmed');
        $this->actingAs($parent)->get($this->url("portal/results?child={$this->students['Ahmed']}"))->assertOk()->assertInertia(fn (Assert $a) => $a->has('results', 0));
        $this->get($this->url("portal/results/{$exam->id}/report-card"))->assertNotFound();

        $this->actingAs($this->owner)->post($this->url("exams/{$exam->id}/publish"))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inTenant(fn () => UserNotification::query()->where('user_id', $parent->id)->where('type', 'result')->count()));
        $this->actingAs($parent)->get($this->url('portal/results'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('results', 1)->where('results.0.exam', 'Term 1')->where('results.0.subjects.0.subject', 'Maths'));
        $this->get($this->url("portal/results/{$exam->id}/report-card"))->assertOk()->assertSee('REPORT CARD')->assertSee('Ahmed')->assertDontSee('Bilal');
        $this->assertStringStartsWith('%PDF', $this->get($this->url("portal/results/{$exam->id}/report-card?pdf=1"))->getContent());
    }

    public function test_fee_statement_and_own_receipts_only(): void
    {
        $this->get($this->url('fees/structure'))->assertOk(); // default fee heads
        $tuition = $this->inTenant(fn () => FeeHead::query()->where('code', 'TUITION')->value('id'));
        foreach ($this->students as $id) {
            $this->inTenant(fn () => StudentFeeProfile::query()->create(['student_id' => $id, 'fee_head_id' => $tuition, 'amount' => 3000, 'discount_type' => 'none', 'discount_value' => 0, 'effective_from' => '2026-04-01']));
        }
        $this->post($this->url('fees/generate'), ['kind' => 'monthly', 'period' => '2026-12', 'scope' => 'all', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-05'])->assertSessionHasNoErrors();
        $inv = fn (string $name) => $this->inTenant(fn () => FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $this->students[$name])->firstOrFail());
        foreach (['Ahmed', 'Bilal'] as $name) {
            $this->post($this->url('fees/collect'), ['lines' => [$inv($name)->id => ['amount' => 1000]], 'paid_on' => '2026-12-08', 'method' => 'cash'])->assertSessionHasNoErrors();
        }
        $groups = $this->inTenant(fn () => FeePayment::query()->withoutGlobalScope('branch')->get()->keyBy(fn ($p) => array_search($p->student_id, $this->students, true))->map->receipt_group);

        $parent = $this->parentOf('Ahmed');
        $this->actingAs($parent)->get($this->url("portal/fees?child={$this->students['Ahmed']}"))->assertOk()
            ->assertInertia(fn (Assert $a) => $a->where('totals.balance', 2000)->where('totals.overdue', 2000)->has('invoices', 1)->where('invoices.0.status', 'overdue')->has('receipts', 1));
        $this->get($this->url("portal/receipts/{$groups['Ahmed']}"))->assertOk()->assertSee('Ahmed');
        $this->assertStringStartsWith('%PDF', $this->get($this->url("portal/receipts/{$groups['Ahmed']}?pdf=1"))->getContent());
        $this->get($this->url("portal/receipts/{$groups['Bilal']}"))->assertNotFound();
        $this->get($this->url("fees/receipts/{$groups['Ahmed']}"))->assertForbidden();
    }

    public function test_portal_module_gates_and_no_billing_banner_data(): void
    {
        $parent = $this->parentOf('Ahmed');
        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'max_students' => 100, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $plan->syncModules(['portal']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->actingAs($parent)->get($this->url('portal'))->assertOk();
        $this->get($this->url('portal/fees'))->assertNotFound();
        $this->get($this->url('portal/results'))->assertNotFound();
        $plan->syncModules([]);
        $this->get($this->url('portal'))->assertForbidden();
    }

    public function test_teacher_dashboard_shows_marks_to_enter_and_homework(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $sub = $this->inTenant(fn () => Subject::query()->create(['name' => 'English', 'code' => 'E', 'type' => 'theory']));
        $emp = $this->inTenant(function () use ($teacher, $sub) {
            $e = (new Employee)->forceFill(['employee_no' => 'EMP-1', 'name' => $teacher->name, 'is_teacher' => true, 'status' => 'active', 'user_id' => $teacher->id, 'branch_id' => $this->school->mainBranch()->id]);
            $e->save();
            ClassSubject::query()->create(['session_id' => AcademicSession::query()->value('id'), 'class_id' => $this->a->class_id, 'subject_id' => $sub->id, 'teacher_id' => $e->id, 'total_marks_default' => 100]);

            return $e;
        });
        $this->post($this->url('exams'), ['session_id' => $this->inTenant(fn () => AcademicSession::query()->value('id')), 'name' => 'Term 1', 'type' => 'term'])->assertSessionHasNoErrors();
        $exam = $this->inTenant(fn () => Exam::query()->withoutGlobalScope('branch')->firstOrFail());
        $this->post($this->url("exams/{$exam->id}/classes"), ['class_ids' => [$this->a->class_id]])->assertSessionHasNoErrors();

        $this->actingAs($teacher)->get($this->url('dashboard'))->assertOk()->assertInertia(fn (Assert $a) => $a
            ->where('roleLabel', 'Teacher')->where('myWork.marks.0.label', 'Class 3 · English')->where('myWork.marks.0.students', 3)->where('myWork.canHomework', true)
            ->where('recentPayments', null)->where('exams', null));
        $this->actingAs($this->owner)->get($this->url('dashboard'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('roleLabel', 'Owner')->has('exams', 1)->where('myWork', null));
        $this->assertNotNull($emp->id);
    }
}
