<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class StudentFeeAgreement extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'student_id',
        'admission_fee',
        'monthly_fee',
        'annual_fee',
        'exam_fee',
        'transport_fee',
        'lab_fee',
        'library_fee',
        'sports_fee',
        'other_charges_json',
        'discount_type',
        'discount_value',
        'scholarship_amount',
        'late_fine_amount',
        'installments_count',
        'due_day',
        'first_billing_date',
        'effective_date',
        'computed_initial_total',
        'computed_monthly_total',
        'is_current',
    ];

    protected $casts = [
        'other_charges_json' => 'array',
        'first_billing_date' => 'date',
        'effective_date' => 'date',
        'is_current' => 'boolean',
    ];
}
