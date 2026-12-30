<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Attendance\StaffAttendance;
use App\Models\Employee;
use App\Models\Hr\LeaveApplication;
use App\Models\Hr\LeaveType;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\Payslip;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryComponent;
use App\Models\Hr\SalaryHistory;
use App\Models\Hr\SalaryPayment;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrPayrollTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Employee $sana;

    private array $c = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('staff'), ['name' => 'Sana Iqbal', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'joining_date' => '2025-08-01', 'phone' => '0300 1234567'])->assertSessionHasNoErrors();
        $this->sana = $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Iqbal')->firstOrFail());
        $this->get($this->url('payroll/components'))->assertOk(); // default components
        $this->c = $this->inTenant(fn () => SalaryComponent::query()->pluck('id', 'name')->all());
        $this->put($this->url('settings/payroll'), ['absent_deduction' => true, 'deduct_on' => 'basic', 'day_basis' => 'thirty', 'late_as_absent' => 3])->assertSessionHasNoErrors();
    }

    public function test_payslips_open_for_every_staff_member_including_ones_without_salary(): void
    {
        $this->setSalary($this->sana);
        $this->post($this->url('staff'), ['name' => 'No Salary', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'joining_date' => '2025-08-01', 'phone' => '0300 1234568'])->assertSessionHasNoErrors();
        $run = $this->prepare();
        foreach ($this->inTenant(fn () => Payslip::query()->where('run_id', $run->id)->pluck('id')) as $id) {
            $this->get($this->url("payroll/runs/{$run->id}/payslips?ids[]={$id}"))->assertOk();
        }
        $this->get($this->url("payroll/runs/{$run->id}/payslips"))->assertOk();
        $this->get($this->url("payroll/runs/{$run->id}/payslips?pdf=1"))->assertOk();
    }

    public function test_payroll_with_no_salaries_says_who_needs_one_instead_of_page_not_found(): void
    {
        $run = $this->prepare();

        $this->get($this->url("payroll/runs/{$run->id}"))->assertOk()->assertInertia(fn ($p) => $p
            ->has('slips', 0)
            ->where('without_salary', fn ($list) => collect($list)->pluck('name')->contains($this->sana->name)));

        $this->get($this->url("payroll/runs/{$run->id}/payslips"))
            ->assertRedirect($this->url("payroll/runs/{$run->id}"))
            ->assertSessionHas('toast');

        // Once the salary is set and payroll recalculated, the person is in and printing works.
        $this->setSalary($this->sana);
        $this->post($this->url("payroll/runs/{$run->id}/regenerate"), ['period' => '2026-12'])->assertSessionHasNoErrors();
        $this->get($this->url("payroll/runs/{$run->id}"))->assertInertia(fn ($p) => $p
            ->where('without_salary', fn ($list) => ! collect($list)->pluck('name')->contains($this->sana->name)));
        $this->get($this->url("payroll/runs/{$run->id}/payslips"))->assertOk();
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function setSalary(Employee $e, float $basic = 30000, ?array $components = null): void
    {
        $components ??= [$this->c['House rent allowance'] => 10, $this->c['Conveyance allowance'] => 2000, $this->c['EOBI (employee share)'] => 370];
        $this->put($this->url("staff/{$e->id}/salary"), ['basic_salary' => $basic, 'components' => $components, 'effective_from' => '2026-12-01', 'reason' => 'Joining salary'])->assertSessionHasNoErrors();
    }

    private function mark(Employee $e, array $days): void
    {
        foreach ($days as $date => $status) {
            $this->post($this->url('attendance/staff'), ['date' => $date, 'rows' => [$e->id => ['status' => $status]]])->assertSessionHasNoErrors();
        }
    }

    private function prepare(string $period = '2026-12'): PayrollRun
    {
        $this->post($this->url('payroll'), ['period' => $period])->assertRedirectContains('/payroll/runs/')->assertSessionHasNoErrors();

        return $this->inTenant(fn () => PayrollRun::query()->withoutGlobalScope('branch')->where('period', $period)->firstOrFail());
    }

    private function slip(PayrollRun $run, ?Employee $e = null): Payslip
    {
        return $this->inTenant(fn () => Payslip::query()->where('run_id', $run->id)->where('employee_id', ($e ?? $this->sana)->id)->firstOrFail());
    }

    public function test_salary_structure_and_history(): void
    {
        $this->put($this->url("staff/{$this->sana->id}/salary"), ['basic_salary' => 30000, 'effective_from' => '2026-12-01'])->assertSessionHasErrors('reason');
        $this->put($this->url("staff/{$this->sana->id}/salary"), ['basic_salary' => 30000, 'components' => [$this->c['House rent allowance'] => 150], 'effective_from' => '2026-12-01', 'reason' => 'x x x'])->assertSessionHasErrors('components.'.$this->c['House rent allowance']);
        $this->setSalary($this->sana);
        $this->get($this->url("staff/{$this->sana->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/staff/show')
            ->where('salary.gross', 35000)->where('salary.net', 34630)->has('salary.history', 4));

        // An increment is logged with old and new values.
        $this->put($this->url("staff/{$this->sana->id}/salary"), ['basic_salary' => 33000, 'components' => [$this->c['House rent allowance'] => 10, $this->c['Conveyance allowance'] => 2000, $this->c['EOBI (employee share)'] => 370], 'effective_from' => '2027-01-01', 'reason' => 'Annual increment'])->assertSessionHasNoErrors();
        $h = $this->inTenant(fn () => SalaryHistory::query()->latest('id')->first());
        $this->assertSame(['Basic salary', '30000.00', '33000.00', 'Annual increment'], [$h->change, $h->old_value, $h->new_value, $h->reason]);

        // A teacher can't see or change salaries.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->put($this->url("staff/{$this->sana->id}/salary"), ['basic_salary' => 99999, 'effective_from' => '2026-12-01', 'reason' => 'hack'])->assertForbidden();
    }

    public function test_payroll_uses_marked_attendance_only(): void
    {
        $this->setSalary($this->sana);
        // Dec 2026: 2 absent, 1 half day, 3 late (3 late = 1 day). Everything else unmarked.
        $this->mark($this->sana, ['2026-12-01' => 'absent', '2026-12-02' => 'absent', '2026-12-03' => 'half_day', '2026-12-04' => 'late', '2026-12-05' => 'late', '2026-12-07' => 'late', '2026-12-08' => 'present']);
        $s = $this->slip($this->prepare());
        $this->assertSame(3.5, $s->attendance['deduct_days']);
        $this->assertSame('3500.00', $s->absent_deduction); // 30000 / 30 × 3.5
        $this->assertSame('35000.00', $s->gross);
        $this->assertSame('31130.00', $s->net); // 35000 − 370 − 3500
        $this->assertGreaterThan(0, $s->attendance['unmarked']);

        // Rule change: no absence deduction.
        $this->put($this->url('settings/payroll'), ['absent_deduction' => false, 'deduct_on' => 'basic', 'day_basis' => 'thirty', 'late_as_absent' => 0]);
        $this->post($this->url('payroll'), ['period' => '2026-12'])->assertSessionHasNoErrors();
        $this->assertSame('34630.00', $this->slip($this->prepare())->net);
    }

    public function test_mid_month_joiner_is_prorated_and_people_without_salary_are_skipped(): void
    {
        $this->setSalary($this->sana);
        $this->post($this->url('staff'), ['name' => 'New Joiner', 'employment_type' => 'contract', 'status' => 'active', 'joining_date' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->post($this->url('staff'), ['name' => 'No Salary', 'employment_type' => 'visiting', 'status' => 'active'])->assertSessionHasNoErrors();
        $new = $this->inTenant(fn () => Employee::query()->withoutGlobalScope('branch')->where('name', 'New Joiner')->first());
        $this->setSalary($new, 31000, []);
        $res = $this->post($this->url('payroll'), ['period' => '2026-12']);
        $res->assertSessionHas('toast', fn ($t) => str_contains(is_array($t) ? ($t['message'] ?? '') : (string) $t, 'No Salary'));
        $run = $this->prepare();
        $this->assertSame(2, $this->inTenant(fn () => Payslip::query()->where('run_id', $run->id)->count()));
        $slip = $this->slip($run, $new);
        $this->assertEqualsWithDelta(17 / 31, $slip->prorate, 0.0001);
        $this->assertSame('17000.00', $slip->gross);
    }

    public function test_advance_recovered_in_installments(): void
    {
        $this->setSalary($this->sana);
        $this->post($this->url('payroll/advances'), ['employee_id' => $this->sana->id, 'amount' => 10000, 'given_on' => '2026-12-02', 'method' => 'cash', 'installment' => 12000, 'start_period' => '2026-12'])->assertSessionHasErrors('installment');
        $this->post($this->url('payroll/advances'), ['employee_id' => $this->sana->id, 'amount' => 10000, 'given_on' => '2026-12-02', 'method' => 'cash', 'installment' => 4000, 'start_period' => '2026-12'])->assertSessionHasNoErrors();

        $run = $this->prepare();
        $this->assertSame('4000.00', $this->slip($run)->advance_deduction);
        $this->post($this->url("payroll/runs/{$run->id}/finalize"))->assertSessionHasNoErrors();
        $adv = $this->inTenant(fn () => SalaryAdvance::query()->withoutGlobalScope('branch')->sole());
        $this->assertSame(6000.0, $this->inTenant(fn () => $adv->remaining()));

        // Cannot cancel once recovery started; cashbook shows the advance as money out.
        $this->post($this->url("payroll/advances/{$adv->id}/cancel"))->assertSessionHasErrors('advance');
        $this->get($this->url('accounts/cashbook?from=2026-12-01&to=2026-12-20'))->assertInertia(fn (Assert $p) => $p->where('data.out', 10000));

        // Keep the subscription running for the months ahead.
        Subscription::query()->where('institution_id', $this->school->id)->update(['ends_at' => '2027-12-31 00:00:00']);
        $this->school->forceFill(['subscription_ends_at' => '2027-12-31 00:00:00'])->save();
        foreach (['2027-01' => '4000.00', '2027-02' => '2000.00'] as $period => $expected) {
            $this->travelTo(CarbonImmutable::parse("{$period}-25 10:00:00", 'Asia/Karachi'));
            $r = $this->prepare($period);
            $this->assertSame($expected, $this->slip($r)->advance_deduction);
            $this->post($this->url("payroll/runs/{$r->id}/finalize"))->assertSessionHasNoErrors();
        }
        $this->assertSame('closed', $this->inTenant(fn () => $adv->fresh()->status));
    }

    public function test_draft_adjustments_finalize_pay_reverse_and_reopen(): void
    {
        $this->setSalary($this->sana);
        $run = $this->prepare();
        $slip = $this->slip($run);
        $this->put($this->url("payroll/payslips/{$slip->id}"), ['bonus' => 5000, 'bonus_note' => 'Eid bonus', 'other_deduction' => 1000])->assertSessionHasErrors('other_deduction_note');
        $this->put($this->url("payroll/payslips/{$slip->id}"), ['bonus' => 5000, 'bonus_note' => 'Eid bonus', 'other_deduction' => 1000, 'other_deduction_note' => 'Broken projector'])->assertSessionHasNoErrors();
        $this->assertSame('38630.00', $slip->fresh()->net); // 34630 + 5000 − 1000

        // Recalculating keeps manual bonus.
        $this->post($this->url("payroll/runs/{$run->id}/regenerate"), ['period' => '2026-12'])->assertSessionHasNoErrors();
        $this->assertSame('5000.00', $slip->fresh()->bonus);

        $this->post($this->url("payroll/runs/{$run->id}/pay"), ['amounts' => [$slip->id => null], 'paid_on' => '2026-12-20', 'method' => 'cash'])->assertSessionHasErrors('run');
        $this->post($this->url("payroll/runs/{$run->id}/finalize"))->assertSessionHasNoErrors();
        $this->put($this->url("payroll/payslips/{$slip->id}"), ['bonus' => 1])->assertSessionHasErrors('run');

        $this->post($this->url("payroll/runs/{$run->id}/pay"), ['amounts' => [$slip->id => 50000], 'paid_on' => '2026-12-20', 'method' => 'bank'])->assertSessionHasErrors("amounts.{$slip->id}");
        $this->post($this->url("payroll/runs/{$run->id}/pay"), ['amounts' => [$slip->id => 20000], 'paid_on' => '2026-12-20', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('partial', $slip->fresh()->status);
        $this->post($this->url("payroll/runs/{$run->id}/pay"), ['amounts' => [$slip->id => null], 'paid_on' => '2026-12-20', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $slip->fresh()->status);

        $this->post($this->url("payroll/runs/{$run->id}/reopen"))->assertSessionHasErrors('run');
        $this->get($this->url('accounts/cashbook?from=2026-12-01&to=2026-12-20'))->assertInertia(fn (Assert $p) => $p->where('data.out', 38630));
        $this->get($this->url('accounts/reports?tab=summary&from=2026-12-01&to=2026-12-31'))->assertInertia(fn (Assert $p) => $p->where('data.salaries', 38630));

        foreach ($this->inTenant(fn () => SalaryPayment::query()->withoutGlobalScope('branch')->pluck('id')) as $pid) {
            $this->post($this->url("payroll/payments/{$pid}/reverse"), ['reason' => 'Recorded twice by mistake'])->assertSessionHasNoErrors();
        }
        $this->assertSame('unpaid', $slip->fresh()->status);
        $this->post($this->url("payroll/runs/{$run->id}/reopen"))->assertSessionHasNoErrors();
        $this->assertSame('draft', $run->fresh()->status);
    }

    public function test_payslips_print_pdf_exports_and_own_payslip(): void
    {
        $this->setSalary($this->sana);
        $this->inTenant(fn () => $this->sana->forceFill(['salary_method' => 'bank', 'bank_name' => 'Meezan Bank', 'bank_account_no' => 'PK36MEZN0001234567890123'])->save());
        $run = $this->prepare();
        $slip = $this->slip($run);
        $this->get($this->url("payroll/runs/{$run->id}/payslips"))->assertOk()->assertSee('Sana Iqbal')->assertSee('DRAFT');
        $this->post($this->url("payroll/runs/{$run->id}/finalize"));
        $pdf = $this->get($this->url("payroll/runs/{$run->id}/payslips?pdf=1&ids[]={$slip->id}"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('Sana Iqbal', $this->get($this->url("payroll/runs/{$run->id}/export?format=csv"))->streamedContent());
        $this->assertStringContainsString('PK36MEZN0001234567890123', $this->get($this->url("payroll/runs/{$run->id}/export?sheet=bank&format=csv"))->streamedContent());

        // Sana's own login sees only her finalized payslip.
        $login = $this->makeStaff($this->school, 'teacher');
        $this->inTenant(fn () => $this->sana->forceFill(['user_id' => $login->id])->save());
        $other = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($login->fresh())->get($this->url("leave/payslips/{$slip->id}"))->assertOk()->assertSee('Sana Iqbal');
        $this->get($this->url('leave'))->assertInertia(fn (Assert $p) => $p->has('me.payslips', 1));
        $this->actingAs($other)->get($this->url("leave/payslips/{$slip->id}"))->assertNotFound();
        $this->get($this->url("payroll/runs/{$run->id}"))->assertForbidden();
    }

    public function test_leave_workflow_balance_attendance_and_unpaid_deduction(): void
    {
        $this->setSalary($this->sana);
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->inTenant(fn () => $this->sana->forceFill(['user_id' => $teacher->id])->save());
        $this->get($this->url('leave'))->assertOk(); // default types
        [$casual, $unpaid] = $this->inTenant(fn () => [LeaveType::query()->where('name', 'Casual leave')->value('id'), LeaveType::query()->where('name', 'Unpaid leave')->value('id')]);

        // Casual leave allows 10 days: 14–26 Dec has 11 working days.
        $this->actingAs($teacher->fresh())->post($this->url('leave'), ['leave_type_id' => $casual, 'from_date' => '2026-12-14', 'to_date' => '2026-12-26', 'reason' => 'Travel'])->assertSessionHasErrors('leave_type_id');
        // Posting someone else's employee id is ignored for non-approvers.
        $this->post($this->url('leave'), ['employee_id' => 999, 'leave_type_id' => $unpaid, 'from_date' => '2026-12-10', 'to_date' => '2026-12-12', 'reason' => 'Family matter'])->assertSessionHasNoErrors();
        $leave = $this->inTenant(fn () => LeaveApplication::query()->sole());
        $this->assertSame([$this->sana->id, 3.0, 'pending'], [$leave->employee_id, $leave->days, $leave->status]);
        $this->post($this->url("leave/{$leave->id}/decide"), ['decision' => 'approve'])->assertForbidden();
        $this->post($this->url('leave'), ['leave_type_id' => $casual, 'from_date' => '2026-12-11', 'to_date' => '2026-12-11', 'reason' => 'Overlap'])->assertSessionHasErrors('from_date');

        $this->actingAs($this->owner)->post($this->url("leave/{$leave->id}/decide"), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post($this->url("leave/{$leave->id}/decide"), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(3, StaffAttendance::query()->withoutGlobalScope('branch')->where('leave_application_id', $leave->id)->where('status', 'leave')->count()));

        // Unpaid leave is deducted: 30000 / 30 × 3.
        $this->assertSame('3000.00', $this->slip($this->prepare())->absent_deduction);

        // Cancelling removes the attendance marks and the deduction.
        $this->post($this->url("leave/{$leave->id}/cancel"))->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(0, StaffAttendance::query()->withoutGlobalScope('branch')->count()));
        $this->post($this->url('payroll'), ['period' => '2026-12']);
        $this->assertSame('0.00', $this->slip($this->prepare())->absent_deduction);

        // Approver records leave for someone and approves it at once.
        $this->post($this->url('leave'), ['employee_id' => $this->sana->id, 'leave_type_id' => $casual, 'from_date' => '2026-12-21', 'to_date' => '2026-12-21', 'half_day' => true, 'reason' => 'Doctor', 'approve_now' => true])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('half_day', StaffAttendance::query()->withoutGlobalScope('branch')->whereDate('date', '2026-12-21')->value('status')));
        $this->get($this->url("staff/{$this->sana->id}"))->assertInertia(fn (Assert $p) => $p->where('leave.balance.0.used', 0.5)->where('leave.balance.0.remaining', 9.5));
    }

    public function test_documents_profile_and_isolation(): void
    {
        $this->post($this->url("staff/{$this->sana->id}/documents"), ['title' => 'CNIC', 'type' => 'cnic', 'file' => UploadedFile::fake()->create('cnic.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->get($this->url("staff/{$this->sana->id}"))->assertInertia(fn (Assert $p) => $p->has('documents', 1));
        $this->put($this->url("staff/{$this->sana->id}"), ['name' => 'Sana Iqbal', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'salary_method' => 'bank', 'bank_account_no' => 'pk36 mezn 0001', 'gender' => 'female'])->assertSessionHasNoErrors();
        $this->assertSame('PK36MEZN0001', $this->inTenant(fn () => $this->sana->fresh()->bank_account_no));

        [, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner)->get("/app/other/staff/{$this->sana->id}")->assertNotFound();
        $this->put("/app/other/staff/{$this->sana->id}/salary", ['basic_salary' => 1, 'effective_from' => '2026-12-01', 'reason' => 'nope'])->assertNotFound();
    }

    public function test_module_gate(): void
    {
        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'max_students' => 100, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $plan->syncModules(['students']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->get($this->url('payroll'))->assertForbidden();
        $this->get($this->url('leave'))->assertForbidden();
        $this->get($this->url("staff/{$this->sana->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('salary', null)->where('leave', null));
    }

    /** Phase 9: staff apply for leave in the app; the owner approves there too. */
    public function test_leave_from_the_app(): void
    {
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->inTenant(fn () => $this->sana->forceFill(['user_id' => $teacher->id])->save());
        $tt = $teacher->createToken('phone')->plainTextToken;
        $ot = $this->owner->createToken('phone')->plainTextToken;
        $as = function (string $t) {
            $this->app['auth']->forgetGuards();

            return $this->flushHeaders()->withToken($t);
        };
        $page = $as($tt)->getJson('/api/v1/leave')->assertOk()->assertJsonPath('can.apply', true)->assertJsonPath('can.approve', false)->json();
        $unpaid = collect($page['types'])->firstWhere('name', 'Unpaid leave')['id'];
        $this->assertNotEmpty($page['me']['balance']);
        $as($tt)->withHeader('Idempotency-Key', 'leave-app-0001')->postJson('/api/v1/leave', ['employee_id' => 999, 'leave_type_id' => $unpaid, 'from_date' => '2026-12-14', 'to_date' => '2026-12-15', 'reason' => 'Family wedding'])
            ->assertCreated()->assertJsonPath('message', 'Leave application sent for approval.');
        $this->assertSame([$this->sana->id, 'pending'], $this->inTenant(fn () => [LeaveApplication::query()->sole()->employee_id, LeaveApplication::query()->sole()->status]));
        $id = $this->inTenant(fn () => LeaveApplication::query()->sole()->id);
        $as($tt)->postJson("/api/v1/leave/{$id}/decide", ['decision' => 'approve'])->assertForbidden();
        $as($tt)->postJson('/api/v1/leave', ['leave_type_id' => $unpaid, 'from_date' => '2026-12-15', 'to_date' => '2026-12-10', 'reason' => 'x y z'])->assertUnprocessable()->assertJsonValidationErrors('to_date');
        $as($ot)->getJson('/api/v1/leave')->assertOk()->assertJsonPath('pendingCount', 1);
        $as($ot)->postJson("/api/v1/leave/{$id}/decide", ['decision' => 'approve'])->assertOk()->assertJsonPath('message', 'Leave approved and marked in staff attendance.');
    }
}
