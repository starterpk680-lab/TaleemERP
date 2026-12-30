<?php

namespace App\Modules\Hr;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Attendance\StaffAttendance;
use App\Models\Employee;
use App\Models\Hr\AdvanceRecovery;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\Payslip;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryPayment;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll for the active branch: draft (recalculate freely, adjust
 * bonus/deductions) → finalize (locks, records advance recoveries) → pay
 * (salary payments, shown in the cashbook). Deductions for absence use only
 * days actually marked in staff attendance — unmarked days are never deducted.
 */
class PayrollService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private SalaryService $salary, private LeaveService $leave) {}

    /** Create or refresh the draft for a month. @return array{run: PayrollRun, skipped: list<string>} */
    public function generate(string $period, User $by): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth();
        $end = $start->endOfMonth();
        if ($start->gt(LocalDate::today()->startOfMonth()->addMonth())) {
            throw ValidationException::withMessages(['period' => 'Payroll can be prepared for the current or next month at the latest.']);
        }
        $rules = $this->settings->all($this->tenant->require())['payroll'];

        return DB::transaction(function () use ($period, $start, $end, $rules, $by) {
            $run = PayrollRun::query()->where('period', $period)->lockForUpdate()->first();
            if ($run?->status === 'finalized') {
                throw ValidationException::withMessages(['period' => 'Payroll for this month is finalized. Reopen it first to make changes.']);
            }
            $working = count($this->leave->workingDates($start, $end));
            $run ??= PayrollRun::query()->create(['period' => $period, 'status' => 'draft', 'rules' => $rules, 'working_days' => $working, 'created_by' => $by->id]);
            $run->update(['rules' => $rules, 'working_days' => $working]);

            $employees = Employee::query()
                ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($w) => $w->whereNotNull('leaving_date')->whereDate('leaving_date', '>=', $start->toDateString())))
                ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $end->toDateString()))
                ->orderBy('name')->get();

            $keep = [];
            $skipped = [];
            foreach ($employees as $e) {
                if ((float) $e->basic_salary <= 0) {
                    $skipped[] = $e->name;

                    continue;
                }
                $slip = Payslip::query()->firstOrNew(['run_id' => $run->id, 'employee_id' => $e->id]);
                $this->compute($slip, $e, $start, $end, $run->rules, $working);
                $keep[] = $slip->id;
            }
            // People no longer in scope (e.g. salary removed) drop out of the draft.
            Payslip::query()->where('run_id', $run->id)->whereNotIn('id', $keep)->each(fn ($s) => $s->paid > 0 ? null : $s->delete());

            return ['run' => $run->fresh(), 'skipped' => $skipped];
        });
    }

    /** Staff working in this month who are left out of payroll because no salary is set. @return list<array{id: int, name: string}> */
    public function withoutSalary(string $period): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth();
        $end = $start->endOfMonth();

        return Employee::query()
            ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($w) => $w->whereNotNull('leaving_date')->whereDate('leaving_date', '>=', $start->toDateString())))
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $end->toDateString()))
            ->where(fn ($q) => $q->whereNull('basic_salary')->orWhere('basic_salary', '<=', 0))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (Employee $e) => ['id' => $e->id, 'name' => $e->name])->all();
    }

    /** Fill a payslip from the salary structure, attendance and advances. Keeps manual bonus/other deductions. */
    public function compute(Payslip $slip, Employee $e, CarbonImmutable $start, CarbonImmutable $end, array $rules, int $working): void
    {
        $from = $e->joining_date && $e->joining_date->gt($start) ? $e->joining_date->toImmutable() : $start;
        $to = $e->leaving_date && $e->leaving_date->lt($end) ? $e->leaving_date->toImmutable() : $end;
        $monthDays = $start->daysInMonth;
        $prorate = round(((int) round($from->startOfDay()->diffInDays($to->startOfDay())) + 1) / $monthDays, 6);

        $s = $this->salary->structure($e);
        $earnings = array_map(fn ($r) => ['name' => $r['name'], 'amount' => round($r['amount'] * $prorate, 2)], $s['earnings']);
        $deductions = array_map(fn ($r) => ['name' => $r['name'], 'amount' => round($r['amount'] * $prorate, 2)], $s['deductions']);

        // Attendance actually marked in this window.
        $rows = StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $e->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->with('leaveApplication.type')->get();
        $c = $rows->countBy('status');
        $unpaidLeave = (float) $rows->filter(fn ($r) => $r->leaveApplication && $r->leaveApplication->type && ! $r->leaveApplication->type->is_paid)
            ->sum(fn ($r) => $r->status === 'half_day' ? 0.5 : 1);
        $late = (int) ($c['late'] ?? 0);
        $lateDays = ($rules['late_as_absent'] ?? 0) > 0 ? intdiv($late, (int) $rules['late_as_absent']) : 0;
        // Half days on unpaid leave are already in $unpaidLeave.
        $halfNotLeave = $rows->where('status', 'half_day')->filter(fn ($r) => ! ($r->leaveApplication && ! $r->leaveApplication->type?->is_paid))->count();
        $deductDays = (float) ($c['absent'] ?? 0) + 0.5 * $halfNotLeave + $lateDays + $unpaidLeave;
        $windowWorking = count($this->leave->workingDates($from, $to));
        $today = LocalDate::today();
        $elapsed = $from->gt($today) ? 0 : count($this->leave->workingDates($from, $to->lt($today) ? $to : $today)); // days that could have been marked so far

        $divisor = match ($rules['day_basis'] ?? 'month_days') {
            'thirty' => 30, 'working_days' => max(1, $working), default => $monthDays
        };
        $base = ($rules['deduct_on'] ?? 'basic') === 'gross' ? $s['gross'] : $s['basic'];
        $absentDeduction = ($rules['absent_deduction'] ?? true) ? round($base / $divisor * $deductDays, 2) : 0.0;

        // Advance recovery: suggested for a new payslip; an existing draft keeps what was set.
        $advance = $slip->exists ? (float) $slip->advance_deduction : $this->suggestedRecovery($e, $start->format('Y-m'));

        $slip->fill([
            'basic' => $s['basic'], 'prorate' => $prorate, 'earnings' => $earnings, 'deductions' => $deductions,
            'attendance' => ['present' => (int) ($c['present'] ?? 0), 'absent' => (int) ($c['absent'] ?? 0), 'late' => $late, 'half_day' => (int) ($c['half_day'] ?? 0), 'leave' => (int) ($c['leave'] ?? 0),
                'unpaid_leave' => $unpaidLeave, 'unmarked' => max(0, $elapsed - $rows->where('date', '<=', $today)->count()), 'deduct_days' => $deductDays, 'working_days' => $windowWorking],
            'absent_deduction' => $absentDeduction,
            'advance_deduction' => $advance,
            'bonus' => $slip->bonus ?? 0, 'other_deduction' => $slip->other_deduction ?? 0,
            'gross' => 0, 'total_deductions' => 0, 'net' => 0,
        ]);
        $slip->save();
        $slip->recalculate();
    }

    /** Installment due on active advances for this month (not more than what is left). */
    public function suggestedRecovery(Employee $e, string $period): float
    {
        $total = 0.0;
        foreach (SalaryAdvance::query()->withoutGlobalScope('branch')->where('employee_id', $e->id)->where('status', 'active')->where('start_period', '<=', $period)->get() as $a) {
            $total += min((float) $a->installment, $a->remaining());
        }

        return round($total, 2);
    }

    /** Manual changes to a draft payslip. */
    public function adjust(Payslip $slip, array $data): void
    {
        $this->assertDraft($slip->run);
        $max = $this->outstandingAdvance($slip->employee);
        if (isset($data['advance_deduction']) && (float) $data['advance_deduction'] > $max + 0.001) {
            throw ValidationException::withMessages(['advance_deduction' => 'Only Rs '.number_format($max).' of advances is outstanding.']);
        }
        $slip->fill([
            'bonus' => round((float) ($data['bonus'] ?? 0), 2), 'bonus_note' => $data['bonus_note'] ?? null,
            'other_deduction' => round((float) ($data['other_deduction'] ?? 0), 2), 'other_deduction_note' => $data['other_deduction_note'] ?? null,
            'advance_deduction' => round((float) ($data['advance_deduction'] ?? $slip->advance_deduction), 2),
            'absent_deduction' => round((float) ($data['absent_deduction'] ?? $slip->absent_deduction), 2),
        ]);
        $slip->recalculate();
    }

    public function outstandingAdvance(Employee $e): float
    {
        return round(SalaryAdvance::query()->withoutGlobalScope('branch')->where('employee_id', $e->id)->where('status', 'active')->get()->sum(fn ($a) => $a->remaining()), 2);
    }

    public function finalize(PayrollRun $run, User $by): void
    {
        $this->assertDraft($run);
        DB::transaction(function () use ($run, $by) {
            foreach ($run->payslips()->with('employee')->get() as $slip) {
                $left = (float) $slip->advance_deduction;
                foreach (SalaryAdvance::query()->withoutGlobalScope('branch')->where('employee_id', $slip->employee_id)->where('status', 'active')->orderBy('given_on')->get() as $a) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, $a->remaining());
                    if ($take > 0) {
                        AdvanceRecovery::query()->updateOrCreate(['advance_id' => $a->id, 'payslip_id' => $slip->id], ['amount' => round($take, 2)]);
                        $left -= $take;
                    }
                }
            }
            $run->forceFill(['status' => 'finalized', 'finalized_by' => $by->id, 'finalized_at' => now()])->save();
            $this->closeRecoveredAdvances($run);
        });
    }

    public function reopen(PayrollRun $run): void
    {
        if ($run->status !== 'finalized') {
            throw ValidationException::withMessages(['run' => 'This payroll is not finalized.']);
        }
        if (SalaryPayment::query()->whereIn('payslip_id', $run->payslips()->pluck('id'))->where('status', 'valid')->exists()) {
            throw ValidationException::withMessages(['run' => 'Salaries have been paid from this payroll. Reverse those payments before reopening.']);
        }
        DB::transaction(function () use ($run) {
            $advanceIds = AdvanceRecovery::query()->whereIn('payslip_id', $run->payslips()->pluck('id'))->pluck('advance_id');
            AdvanceRecovery::query()->whereIn('payslip_id', $run->payslips()->pluck('id'))->delete();
            SalaryAdvance::query()->withoutGlobalScope('branch')->whereIn('id', $advanceIds)->where('status', 'closed')->update(['status' => 'active']);
            $run->forceFill(['status' => 'draft', 'finalized_by' => null, 'finalized_at' => null])->save();
        });
    }

    /**
     * Pay payslips (full balance unless an amount is given).
     *
     * @param  array<int|string, float|string|null>  $amounts  payslip_id => amount
     * @return Collection<int, SalaryPayment>
     */
    public function pay(PayrollRun $run, array $amounts, array $meta, User $by): Collection
    {
        if ($run->status !== 'finalized') {
            throw ValidationException::withMessages(['run' => 'Finalize the payroll before paying salaries.']);
        }
        if ($meta['paid_on'] > LocalDate::today()->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => 'The payment date cannot be in the future.']);
        }

        return DB::transaction(function () use ($run, $amounts, $meta, $by) {
            $slips = $run->payslips()->whereIn('id', array_map('intval', array_keys($amounts)))->lockForUpdate()->with('employee')->get()->keyBy('id');
            $out = collect();
            foreach ($amounts as $id => $amount) {
                $slip = $slips[(int) $id] ?? throw ValidationException::withMessages(['amounts' => 'A payslip was not found. Reload the page.']);
                $amount = $amount === null || $amount === '' ? $slip->balance() : round((float) $amount, 2);
                if ($amount <= 0) {
                    continue;
                }
                if ($amount > $slip->balance() + 0.001) {
                    throw ValidationException::withMessages(["amounts.{$id}" => 'More than the Rs '.number_format($slip->balance())." still due to {$slip->employee->name}."]);
                }
                $p = new SalaryPayment(['payslip_id' => $slip->id, 'employee_id' => $slip->employee_id, 'amount' => $amount, 'paid_on' => $meta['paid_on'], 'method' => $meta['method'], 'reference' => $meta['reference'] ?? null, 'paid_by' => $by->id]);
                $p->forceFill(['branch_id' => $run->branch_id])->save();
                $slip->recalculate();
                $out->push($p);
            }
            if ($out->isEmpty()) {
                throw ValidationException::withMessages(['amounts' => 'Nothing to pay — the selected salaries are already paid.']);
            }

            return $out;
        });
    }

    public function reverse(SalaryPayment $payment, string $reason, User $by): void
    {
        if ($payment->status !== 'valid') {
            throw ValidationException::withMessages(['payment' => 'This payment is already reversed.']);
        }
        DB::transaction(function () use ($payment, $reason, $by) {
            $payment->forceFill(['status' => 'reversed', 'reversed_at' => now(), 'reversed_by' => $by->id, 'reverse_reason' => $reason])->save();
            $payment->payslip->recalculate();
        });
    }

    private function closeRecoveredAdvances(PayrollRun $run): void
    {
        $ids = AdvanceRecovery::query()->whereIn('payslip_id', $run->payslips()->pluck('id'))->pluck('advance_id')->unique();
        foreach (SalaryAdvance::query()->withoutGlobalScope('branch')->whereIn('id', $ids)->get() as $a) {
            if ($a->remaining() <= 0.001) {
                $a->update(['status' => 'closed']);
            }
        }
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => 'This payroll is finalized. Reopen it to make changes.']);
        }
    }
}
