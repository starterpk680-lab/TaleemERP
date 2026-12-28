<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Models\Students\Student;
use App\Modules\Students\AdmissionPrefix;
use App\Rules\PakistaniMobile;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Validation for admission and student edits (father/mother → guardian fallback). */
class StudentRules
{
    /** @return array<string, mixed> */
    public static function validate(Request $request, ?Student $student = null): array
    {
        $tenant = app(TenantContext::class)->require();
        $settings = app(InstitutionSettings::class)->all($tenant)['students'];
        foreach (['father', 'mother', 'guardian'] as $p) {
            if ($request->filled("{$p}.cnic")) {
                $request->merge([$p => [...$request->input($p), 'cnic' => preg_replace('/\D/', '', (string) $request->input("{$p}.cnic"))]]);
            }
        }
        if ($request->filled('b_form_no')) {
            $request->merge(['b_form_no' => preg_replace('/\D/', '', (string) $request->input('b_form_no'))]);
        }

        $creating = $student === null;
        $guardianNeeded = $request->boolean('father.not_available') || $request->boolean('mother.not_available');
        $person = fn (string $p, bool $required) => [
            "{$p}.not_available" => ['boolean'],
            "{$p}.name" => [$required ? 'required' : 'nullable', 'string', 'max:120'],
            "{$p}.phone" => ['nullable', 'string', 'max:30', new PakistaniMobile],
            "{$p}.cnic" => ['nullable', 'digits:13'],
            "{$p}.occupation" => ['nullable', 'string', 'max:80'],
        ];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'gender' => ['required', Rule::in(array_keys(Student::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1990-01-01'],
            'b_form_no' => [$settings['require_b_form'] ? 'required' : 'nullable', 'digits:13'],
            'religion' => ['nullable', 'string', 'max:30'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:80'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'admission_date' => ['required', 'date', 'before_or_equal:'.now()->addMonths(3)->toDateString()],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'medical_notes' => ['nullable', 'string', 'max:2000'],
            ...$person('father', ! $request->boolean('father.not_available')),
            ...$person('mother', ! $request->boolean('mother.not_available')),
            'guardian.name' => [$guardianNeeded ? 'required' : 'nullable', 'string', 'max:120'],
            'guardian.relation_detail' => [$guardianNeeded ? 'required' : 'nullable', 'string', 'max:40'],
            'guardian.phone' => [$guardianNeeded ? 'required' : 'nullable', 'string', 'max:30', new PakistaniMobile],
            'guardian.cnic' => ['nullable', 'digits:13'],
            'guardian.occupation' => ['nullable', 'string', 'max:80'],
            'primary_contact' => ['nullable', Rule::in(['father', 'mother', 'guardian'])],
            'family_guardian_ids' => ['array', 'max:5'],
            'family_guardian_ids.*' => ['integer', TenantRules::exists('guardians')],
            // Placement and fees (admission only)
            'admission_no' => [$creating ? 'nullable' : 'prohibited', 'bail', 'string', 'max:30', Rule::unique('students', 'admission_no')->where('institution_id', $tenant->id),
                fn (string $a, mixed $v, \Closure $fail) => AdmissionPrefix::used((string) $v) ? $fail('This admission number was used before by another student.') : null],
            'session_id' => [$creating ? 'required' : 'prohibited', TenantRules::exists('academic_sessions')],
            'section_id' => [$creating ? 'required' : 'prohibited', 'integer'],
            'roll_no' => [$creating ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:9999'],
            'fees' => [$creating ? 'array' : 'prohibited'],
            'fees.*.fee_head_id' => ['required', 'distinct', TenantRules::exists('fee_heads')],
            'fees.*.amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'fees.*.discount_type' => ['nullable', Rule::in(['none', 'percent', 'fixed'])],
            'fees.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'fees.*.discount_reason' => ['nullable', 'string', 'max:120'],
        ], [
            'father.name.required' => 'Enter the father’s name, or tick “Father not available” and add a guardian.',
            'mother.name.required' => 'Enter the mother’s name, or tick “Mother not available” and add a guardian.',
            'guardian.name.required' => 'A guardian is needed when a parent is not available.',
            'guardian.relation_detail.required' => 'How is the guardian related (e.g. Uncle, Grandfather)?',
            'guardian.phone.required' => 'Give the guardian’s mobile number.',
            'b_form_no.digits' => 'B-Form / CNIC number must have 13 digits.',
            '*.cnic.digits' => 'CNIC must have 13 digits (e.g. 35202-1234567-1).',
        ]);

        // At least one way to reach the family.
        if (! ($data['father']['phone'] ?? null) && ! ($data['mother']['phone'] ?? null) && ! ($data['guardian']['phone'] ?? null) && empty($data['family_guardian_ids'])) {
            throw ValidationException::withMessages(['father.phone' => 'Give at least one parent or guardian mobile number.']);
        }
        foreach ($data['fees'] ?? [] as $i => $row) {
            if (($row['discount_type'] ?? 'none') === 'percent' && (float) ($row['discount_value'] ?? 0) > 100) {
                throw ValidationException::withMessages(["fees.{$i}.discount_value" => 'A percentage discount cannot be more than 100%.']);
            }
            if (($row['discount_type'] ?? 'none') === 'fixed' && (float) ($row['discount_value'] ?? 0) > (float) ($row['amount'] ?? 0)) {
                throw ValidationException::withMessages(["fees.{$i}.discount_value" => 'The discount cannot be more than the fee.']);
            }
        }

        return $data;
    }
}
