<?php

namespace App\Services;

class FeeCalculationService
{
    public function computeTotals(array $feeInput): array
    {
        $admission = max(0, (float) ($feeInput['admission_fee'] ?? 0));
        $monthly = max(0, (float) ($feeInput['monthly_fee'] ?? 0));
        $annual = max(0, (float) ($feeInput['annual_fee'] ?? 0));
        $exam = max(0, (float) ($feeInput['exam_fee'] ?? 0));
        $transport = max(0, (float) ($feeInput['transport_fee'] ?? 0));
        $lab = max(0, (float) ($feeInput['lab_fee'] ?? 0));
        $library = max(0, (float) ($feeInput['library_fee'] ?? 0));
        $sports = max(0, (float) ($feeInput['sports_fee'] ?? 0));

        $otherTotal = 0.0;
        if (!empty($feeInput['other_charges_json']) && is_array($feeInput['other_charges_json'])) {
            foreach ($feeInput['other_charges_json'] as $charge) {
                $otherTotal += max(0, (float) ($charge['amount'] ?? 0));
            }
        }

        $monthlyGross = $monthly + $transport + $lab + $library + $sports;
        $discountType = ($feeInput['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
        $discountVal = max(0, (float) ($feeInput['discount_value'] ?? 0));
        $scholarship = max(0, (float) ($feeInput['scholarship_amount'] ?? 0));

        $discountAmount = $discountType === 'percent'
            ? round(($monthlyGross * min($discountVal, 100)) / 100, 2)
            : min($discountVal, $monthlyGross);

        $computedMonthlyTotal = max(0, round($monthlyGross - $discountAmount - $scholarship, 2));
        $computedInitialTotal = round($admission + $annual + $exam + $otherTotal + $computedMonthlyTotal, 2);

        return [
            'computed_monthly_total' => $computedMonthlyTotal,
            'computed_initial_total' => $computedInitialTotal,
        ];
    }
}
