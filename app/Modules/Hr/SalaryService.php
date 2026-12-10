<?php

namespace App\Modules\Hr;

use App\Models\Employee;
use App\Models\Hr\EmployeeSalaryComponent;
use App\Models\Hr\SalaryComponent;
use App\Models\Hr\SalaryHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Salary structure changes, each recorded in the append-only salary history with a reason. */
class SalaryService
{
    /**
     * @param  array<int|string, float|string|null>  $components  component_id => value (null/'' removes)
     * @return int number of changes recorded
     */
    public function update(Employee $employee, float $basic, array $components, string $effective, string $reason, User $by): int
    {
        return DB::transaction(function () use ($employee, $basic, $components, $effective, $reason, $by) {
            $changes = 0;
            $log = function (string $what, ?float $old, ?float $new) use ($employee, $effective, $reason, $by, &$changes) {
                SalaryHistory::query()->create(['employee_id' => $employee->id, 'change' => $what, 'old_value' => $old, 'new_value' => $new, 'effective_from' => $effective, 'reason' => $reason, 'changed_by' => $by->id]);
                $changes++;
            };

            $old = (float) $employee->basic_salary;
            if (abs($old - $basic) > 0.001) {
                $employee->forceFill(['basic_salary' => round($basic, 2)])->save();
                $log('Basic salary', $old > 0 ? $old : null, round($basic, 2));
            }

            $existing = EmployeeSalaryComponent::query()->where('employee_id', $employee->id)->get()->keyBy('component_id');
            $names = SalaryComponent::query()->pluck('name', 'id');
            $calc = SalaryComponent::query()->pluck('calc', 'id');
            foreach ($components as $id => $value) {
                $id = (int) $id;
                if (! isset($names[$id])) {
                    continue;
                }
                $label = $names[$id].($calc[$id] === 'percent' ? ' (% of basic)' : '');
                $row = $existing[$id] ?? null;
                $value = ($value === null || $value === '') ? null : round((float) $value, 2);
                if ($value === null || $value == 0) {
                    if ($row) {
                        $log($label, (float) $row->value, null);
                        $row->delete();
                    }

                    continue;
                }
                if (! $row) {
                    EmployeeSalaryComponent::query()->create(['employee_id' => $employee->id, 'component_id' => $id, 'value' => $value]);
                    $log($label, null, $value);
                } elseif (abs((float) $row->value - $value) > 0.001) {
                    $log($label, (float) $row->value, $value);
                    $row->update(['value' => $value]);
                }
            }

            return $changes;
        });
    }

    /** @return array{basic: float, earnings: list<array{name: string, amount: float}>, deductions: list<array{name: string, amount: float}>, gross: float, net: float} */
    public function structure(Employee $employee): array
    {
        $basic = (float) $employee->basic_salary;
        $rows = EmployeeSalaryComponent::query()->where('employee_id', $employee->id)->with('component')->get()->filter(fn ($r) => $r->component?->is_active)->sortBy(fn ($r) => $r->component->sort_order);
        $earn = $rows->where('component.type', 'earning')->map(fn ($r) => ['name' => $r->component->name, 'amount' => $r->component->amountFor((float) $r->value, $basic)])->values()->all();
        $ded = $rows->where('component.type', 'deduction')->map(fn ($r) => ['name' => $r->component->name, 'amount' => $r->component->amountFor((float) $r->value, $basic)])->values()->all();
        $gross = round($basic + array_sum(array_column($earn, 'amount')), 2);

        return ['basic' => $basic, 'earnings' => $earn, 'deductions' => $ded, 'gross' => $gross, 'net' => round($gross - array_sum(array_column($ded, 'amount')), 2)];
    }
}
