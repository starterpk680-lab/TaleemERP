<?php

namespace App\Modules\Hr;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Attendance\StaffAttendance;
use App\Models\Employee;
use App\Models\Hr\LeaveApplication;
use App\Models\Hr\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave: working-day counting, balances per calendar year, and the
 * apply → approve/reject → (cancel) workflow. Approval marks the days as
 * "leave" in staff attendance; cancelling removes those marks.
 */
class LeaveService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    /** @return list<string> working dates (Y-m-d) between two dates */
    public function workingDates(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = array_map('intval', (array) $this->settings->get($this->tenant->require(), 'academic.working_days', [1, 2, 3, 4, 5, 6]));

        return collect(CarbonPeriod::create($from, $to))->filter(fn ($d) => in_array($d->dayOfWeekIso, $days, true))->map(fn ($d) => $d->toDateString())->values()->all();
    }

    public function apply(Employee $employee, array $data, User $by): LeaveApplication
    {
        $from = CarbonImmutable::parse($data['from_date']);
        $to = CarbonImmutable::parse($data['to_date']);
        $half = (bool) ($data['half_day'] ?? false) && $from->isSameDay($to);
        $dates = $this->workingDates($from, $to);
        if ($dates === []) {
            throw ValidationException::withMessages(['to_date' => 'These dates have no working days (see Settings → School day).']);
        }
        $overlap = LeaveApplication::query()->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
            ->whereDate('from_date', '<=', $to->toDateString())->whereDate('to_date', '>=', $from->toDateString())->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['from_date' => 'There is already a leave application for some of these days.']);
        }
        $type = LeaveType::query()->where('is_active', true)->findOrFail($data['leave_type_id']);
        $days = $half ? 0.5 : count($dates);
        if ($type->days_per_year > 0) {
            $b = $this->balance($employee, $from->year)[$type->id] ?? null;
            if ($b && $days > $b['remaining'] + 0.001) {
                throw ValidationException::withMessages(['leave_type_id' => "Only {$b['remaining']} days of {$type->name} are left this year. Choose another type, such as unpaid leave."]);
            }
        }

        return LeaveApplication::query()->create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
            'days' => $days, 'half_day' => $half, 'reason' => $data['reason'], 'status' => 'pending', 'applied_by' => $by->id,
        ]);
    }

    public function decide(LeaveApplication $leave, bool $approve, ?string $note, User $by): void
    {
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'This application has already been decided.']);
        }
        DB::transaction(function () use ($leave, $approve, $note, $by) {
            $leave->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            if ($approve) {
                $this->markAttendance($leave, $by);
            }
        });
    }

    public function cancel(LeaveApplication $leave, User $by): void
    {
        if (! in_array($leave->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages(['leave' => 'Only pending or approved leave can be cancelled.']);
        }
        DB::transaction(function () use ($leave, $by) {
            StaffAttendance::query()->withoutGlobalScope('branch')->where('leave_application_id', $leave->id)->delete();
            $leave->forceFill(['status' => 'cancelled', 'decided_by' => $leave->decided_by ?? $by->id, 'decided_at' => $leave->decided_at ?? now()])->save();
        });
    }

    /** Mark approved leave in staff attendance — never over a day already marked present/late. */
    private function markAttendance(LeaveApplication $leave, User $by): void
    {
        $employee = $leave->employee;
        foreach ($this->workingDates($leave->from_date->toImmutable(), $leave->to_date->toImmutable()) as $date) {
            $row = StaffAttendance::query()->withoutGlobalScope('branch')->where('employee_id', $employee->id)->whereDate('date', $date)->first();
            if ($row && in_array($row->status, ['present', 'late'], true)) {
                continue;
            }
            $status = $leave->half_day ? 'half_day' : 'leave';
            if ($row) {
                $row->forceFill(['status' => $status, 'leave_application_id' => $leave->id, 'remark' => $leave->type?->name, 'marked_by' => $by->id])->save();
            } else {
                $new = new StaffAttendance(['employee_id' => $employee->id, 'date' => $date, 'status' => $status, 'remark' => $leave->type?->name, 'marked_by' => $by->id]);
                $new->forceFill(['branch_id' => $employee->branch_id, 'leave_application_id' => $leave->id])->save();
            }
        }
    }

    /** @return array<int, array{type: string, allowed: int, used: float, pending: float, remaining: float, paid: bool}> */
    public function balance(Employee $employee, int $year): array
    {
        $apps = LeaveApplication::query()->where('employee_id', $employee->id)->whereIn('status', ['approved', 'pending'])
            ->whereYear('from_date', $year)->selectRaw('leave_type_id, status, sum(days) d')->groupBy('leave_type_id', 'status')->get();
        $out = [];
        foreach (LeaveType::query()->orderBy('id')->get() as $t) {
            $used = (float) $apps->where('leave_type_id', $t->id)->where('status', 'approved')->sum('d');
            $pending = (float) $apps->where('leave_type_id', $t->id)->where('status', 'pending')->sum('d');
            if (! $t->is_active && $used == 0 && $pending == 0) {
                continue;
            }
            $out[$t->id] = ['type' => $t->name, 'allowed' => $t->days_per_year, 'used' => $used, 'pending' => $pending, 'remaining' => $t->days_per_year > 0 ? max(0, $t->days_per_year - $used - $pending) : 0, 'paid' => $t->is_paid];
        }

        return $out;
    }
}
