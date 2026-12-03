<?php

namespace App\Services;

class SalaryCalculationService
{
    public function compute(array $input): array
    {
        $basic = max(0, (float) ($input['basic_salary'] ?? 0));
        $house = max(0, (float) ($input['house_allowance'] ?? 0));
        $medical = max(0, (float) ($input['medical_allowance'] ?? 0));
        $transport = max(0, (float) ($input['transport_allowance'] ?? 0));
        $otherAllowances = max(0, (float) ($input['other_allowances'] ?? 0));
        $bonuses = max(0, (float) ($input['bonuses'] ?? 0));

        $tax = max(0, (float) ($input['tax_deduction'] ?? 0));
        $pf = max(0, (float) ($input['provident_fund'] ?? 0));
        $advance = max(0, (float) ($input['advance_deduction'] ?? 0));
        $loan = max(0, (float) ($input['loan_deduction'] ?? 0));
        $otherDeductions = max(0, (float) ($input['other_deductions'] ?? 0));

        $gross = round($basic + $house + $medical + $transport + $otherAllowances + $bonuses, 2);
        $totalDeductions = round($tax + $pf + $advance + $loan + $otherDeductions, 2);
        $net = max(0, round($gross - $totalDeductions, 2));

        return [
            'gross_salary' => $gross,
            'net_salary' => $net,
        ];
    }
}
