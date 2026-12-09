<?php

namespace App\Modules\Students;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\Section;
use App\Models\Sequence;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\Students\StudentStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admits a student: record, family links, enrolment with roll number, fee profile. */
class AdmissionService
{
    public function __construct(
        private TenantContext $tenant,
        private SequenceGenerator $numbers,
        private RollNumbers $rolls,
        private FamilyService $families,
        private FeeProfileService $fees,
        private PlanLimits $limits,
        private InstitutionSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated admission data (see StudentRequest)
     */
    public function admit(array $data, User $by): Student
    {
        $institution = $this->tenant->require();
        $this->limits->assertCanAdd($institution, 'students');

        return DB::transaction(function () use ($data, $by, $institution) {
            $section = Section::query()->with('schoolClass')->findOrFail($data['section_id']);

            $student = new Student($this->studentAttributes($data));
            $student->admission_no = ($data['admission_no'] ?? null) ?: $this->nextAdmissionNo($institution->id, (string) $this->settings->get($institution, 'students.admission_prefix', 'ADM-'));
            $student->branch_id = $section->schoolClass->branch_id;
            $student->status = 'active';
            $student->created_by = $by->id;
            $student->save();

            $this->syncFamily($student, $data);

            $roll = $data['roll_no'] ?? null;
            if ($roll && $this->rolls->taken($data['session_id'], $section->id, (int) $roll)) {
                throw ValidationException::withMessages(['roll_no' => "Roll number {$roll} is already used in this section."]);
            }
            StudentEnrollment::query()->create([
                'student_id' => $student->id, 'session_id' => $data['session_id'], 'class_id' => $section->class_id, 'section_id' => $section->id,
                'roll_no' => $roll ?: $this->rolls->next($data['session_id'], $section->id), 'status' => 'active', 'enrolled_on' => $data['admission_date'],
            ]);

            foreach ($data['fees'] ?? [] as $row) {
                if ($row['amount'] === null || $row['amount'] === '') {
                    continue;
                }
                $this->fees->set($student, [...$row, 'effective_from' => $data['admission_date']], 'Set at admission', $by);
            }

            StudentStatusHistory::query()->create([
                'student_id' => $student->id, 'action' => 'admitted', 'to_status' => 'active', 'details' => 'Admitted to '.$section->label(),
                'effective_on' => $data['admission_date'], 'changed_by' => $by->id,
            ]);

            return $student;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $student->fill($this->studentAttributes($data))->save();
            $this->syncFamily($student, $data);

            return $student;
        });
    }

    /**
     * Link father, mother and (when a parent is not available) another guardian.
     * Reuses existing guardians (siblings) via family selection or CNIC/phone match.
     *
     * @param  array<string, mixed>  $data
     */
    public function syncFamily(Student $student, array $data): void
    {
        $links = [];
        $existing = collect($data['family_guardian_ids'] ?? [])->map(fn ($id) => (int) $id);
        $familyGuardians = $existing->isNotEmpty() ? Guardian::query()->whereIn('id', $existing)->get()->keyBy('relation') : collect();

        foreach (['father', 'mother'] as $rel) {
            if (! empty($data[$rel]['not_available'])) {
                continue;
            }
            $g = $familyGuardians->get($rel);
            if ($g) {
                // Same person for every sibling: corrections here show for all of them.
                $g->fill(array_filter([
                    'name' => $data[$rel]['name'] ?? null,
                    'phone' => PhoneNumber::normalize($data[$rel]['phone'] ?? null),
                    'cnic' => isset($data[$rel]['cnic']) ? preg_replace('/\D/', '', (string) $data[$rel]['cnic']) ?: null : null,
                    'occupation' => $data[$rel]['occupation'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''))->save();
            } elseif (! empty($data[$rel]['name'])) {
                $g = $this->fromSiblings($links, $rel, $data[$rel]) ?? $this->families->resolve([...$data[$rel], 'relation' => $rel, 'address' => $data['address'] ?? null]);
            }
            if ($g) {
                $links[$g->id] = ['relation' => $rel, 'is_primary' => false];
            }
        }

        $needsGuardian = ! empty($data['father']['not_available']) || ! empty($data['mother']['not_available']) || ! empty($data['guardian']['name']);
        if ($needsGuardian && ! empty($data['guardian']['name'])) {
            $g = $familyGuardians->get('guardian');
            if ($g) {
                $g->fill(array_filter(['name' => $data['guardian']['name'], 'relation_detail' => $data['guardian']['relation_detail'] ?? null, 'phone' => PhoneNumber::normalize($data['guardian']['phone'] ?? null), 'occupation' => $data['guardian']['occupation'] ?? null], fn ($v) => $v !== null && $v !== ''))->save();
            } else {
                $g = $this->fromSiblings($links, 'guardian', $data['guardian']) ?? $this->families->resolve([...$data['guardian'], 'relation' => 'guardian', 'address' => $data['address'] ?? null]);
            }
            $links[$g->id] = ['relation' => 'guardian', 'is_primary' => false];
        }

        // Primary contact: chosen one, else father, else guardian, else mother.
        $primary = $data['primary_contact'] ?? null;
        $byRelation = collect($links)->mapWithKeys(fn ($v, $id) => [$v['relation'] => $id]);
        $primaryId = $byRelation[$primary] ?? $byRelation['father'] ?? $byRelation['guardian'] ?? $byRelation['mother'] ?? null;
        if ($primaryId) {
            $links[$primaryId]['is_primary'] = true;
        }

        $student->guardians()->sync($links);
        $student->father_name = ! empty($data['father']['not_available']) ? null : ($data['father']['name'] ?? $familyGuardians->get('father')?->name);
        $student->mother_name = ! empty($data['mother']['not_available']) ? null : ($data['mother']['name'] ?? $familyGuardians->get('mother')?->name);
        $student->saveQuietly();
    }

    /** Next admission number; follows the prefix in Settings → Students (the counter carries on). */
    private function nextAdmissionNo(int $institutionId, string $prefix): string
    {
        Sequence::query()->where('institution_id', $institutionId)->where('key', 'admission')->where('prefix', '!=', $prefix)->update(['prefix' => $prefix]);

        do {
            $number = $this->numbers->next('admission', $institutionId, $prefix);
        } while (Student::query()->withoutGlobalScope('branch')->withTrashed()->where('admission_no', $number)->exists()); // skip numbers typed in by hand

        return $number;
    }

    /**
     * When a parent already recognised (by CNIC/mobile) has other children here,
     * reuse the other parent of those children if the name matches — so a mother
     * entered without a mobile number is not duplicated for every sibling.
     *
     * @param  array<int, array{relation: string, is_primary: bool}>  $links
     * @param  array<string, mixed>  $person
     */
    private function fromSiblings(array $links, string $relation, array $person): ?Guardian
    {
        if ($links === [] || empty($person['name']) || ! empty($person['cnic'])) {
            return null;
        }
        $name = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $person['name'])));
        $siblingIds = DB::table('guardian_student')->whereIn('guardian_id', array_keys($links))->pluck('student_id');
        $candidate = Guardian::query()->where('relation', $relation)
            ->whereHas('students', fn ($q) => $q->withoutGlobalScope('branch')->whereIn('students.id', $siblingIds))
            ->get()->first(fn (Guardian $g) => mb_strtolower(preg_replace('/\s+/', ' ', trim($g->name))) === $name);
        if (! $candidate) {
            return null;
        }
        $phone = PhoneNumber::normalize($person['phone'] ?? null);
        if ($phone && $candidate->phone && $candidate->phone !== $phone) {
            return null; // same name, different person
        }
        $candidate->fill(array_filter(['phone' => $phone, 'occupation' => $person['occupation'] ?? null], fn ($v, $k) => filled($v) && blank($candidate->{$k}), ARRAY_FILTER_USE_BOTH))->save();

        return $candidate;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function studentAttributes(array $data): array
    {
        return [
            'name' => $data['name'], 'date_of_birth' => $data['date_of_birth'] ?? null, 'gender' => $data['gender'] ?? null,
            'b_form_no' => isset($data['b_form_no']) ? preg_replace('/\D/', '', (string) $data['b_form_no']) ?: null : null,
            'religion' => $data['religion'] ?? null, 'blood_group' => $data['blood_group'] ?? null,
            'phone' => PhoneNumber::normalize($data['phone'] ?? null), 'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null, 'city' => $data['city'] ?? null, 'previous_school' => $data['previous_school'] ?? null,
            'admission_date' => $data['admission_date'],
            'emergency_contact_name' => $data['emergency_contact_name'] ?? null, 'emergency_contact_phone' => PhoneNumber::normalize($data['emergency_contact_phone'] ?? null),
            'medical_notes' => $data['medical_notes'] ?? null,
        ];
    }
}
