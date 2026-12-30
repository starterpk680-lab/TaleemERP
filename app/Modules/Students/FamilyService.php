<?php

namespace App\Modules\Students;

use App\Core\Phone\PhoneNumber;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use Illuminate\Support\Collection;

/**
 * Families: parents/guardians are shared between siblings. When a new student
 * is admitted with a father/mother/guardian whose CNIC or mobile number is
 * already on record, the existing guardian is reused, so brothers and sisters
 * are linked automatically and the family has one parent-portal login.
 */
class FamilyService
{
    /** Search families by guardian name, phone, CNIC, or a child's name / admission no. @return list<array<string, mixed>> */
    public function search(string $term, int $limit = 8): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 3) {
            return [];
        }
        $digits = preg_replace('/\D/', '', $term);
        $phone = PhoneNumber::normalize($term);

        $guardians = Guardian::query()
            ->where(function ($q) use ($term, $digits, $phone) {
                $q->where('name', 'like', "%{$term}%");
                if ($phone) {
                    $q->orWhere('phone', $phone)->orWhere('alt_phone', $phone);
                }
                if (strlen($digits) === 13) {
                    $q->orWhere('cnic', $digits);
                }
                $q->orWhereHas('students', fn ($s) => $s->withoutGlobalScope('branch')->where(fn ($w) => $w->where('students.name', 'like', "%{$term}%")->orWhere('admission_no', $term)));
            })
            ->with(['students' => fn ($q) => $q->withoutGlobalScope('branch')->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])])
            ->limit(30)->get();

        // Group guardians into families: guardians sharing any child belong together.
        $families = [];
        foreach ($guardians as $g) {
            $childIds = $g->students->pluck('id')->all();
            $key = null;
            foreach ($families as $k => $f) {
                if (array_intersect($f['child_ids'], $childIds) || in_array($g->id, $f['guardian_ids'], true)) {
                    $key = $k;
                    break;
                }
            }
            if ($key === null) {
                $first = $g->students->first();
                $families[] = ['guardian_ids' => [], 'child_ids' => [], 'guardians' => [], 'children' => [], 'address' => $first?->address, 'city' => $first?->city];
                $key = array_key_last($families);
            }
            $families[$key]['guardian_ids'][] = $g->id;
            $families[$key]['guardians'][] = $this->guardianPayload($g);
            foreach ($g->students as $s) {
                if (! in_array($s->id, $families[$key]['child_ids'], true)) {
                    $families[$key]['child_ids'][] = $s->id;
                    $families[$key]['children'][] = $this->childPayload($s);
                }
            }
        }

        // Pull in the other parent of each family so the form can fill both.
        foreach ($families as &$f) {
            $more = Guardian::query()->whereNotIn('id', $f['guardian_ids'])->whereHas('students', fn ($q) => $q->withoutGlobalScope('branch')->whereIn('students.id', $f['child_ids']))->get();
            foreach ($more as $g) {
                $f['guardian_ids'][] = $g->id;
                $f['guardians'][] = $this->guardianPayload($g);
            }
            unset($f['child_ids']);
        }

        return array_slice($families, 0, $limit);
    }

    /**
     * Find an existing guardian for this relation by CNIC (exact) or mobile number,
     * or create one. Missing details on an existing record are filled in.
     *
     * @param  array<string, mixed>  $data  name, relation, cnic, phone, …
     */
    public function resolve(array $data): Guardian
    {
        $cnic = isset($data['cnic']) ? preg_replace('/\D/', '', (string) $data['cnic']) ?: null : null;
        $phone = PhoneNumber::normalize($data['phone'] ?? null);

        $existing = null;
        if ($cnic) {
            $existing = Guardian::query()->where('cnic', $cnic)->first();
        }
        if (! $existing && $phone) {
            $existing = Guardian::query()->where('phone', $phone)->where('relation', $data['relation'])->first();
        }

        $values = array_filter([
            'name' => $data['name'] ?? null, 'relation' => $data['relation'], 'relation_detail' => $data['relation_detail'] ?? null, 'cnic' => $cnic, 'phone' => $phone,
            'alt_phone' => PhoneNumber::normalize($data['alt_phone'] ?? null), 'email' => $data['email'] ?? null, 'occupation' => $data['occupation'] ?? null, 'address' => $data['address'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($existing) {
            // Never overwrite what is on record silently — only fill gaps.
            $existing->fill(array_filter($values, fn ($v, $k) => blank($existing->{$k}), ARRAY_FILTER_USE_BOTH))->save();

            return $existing;
        }

        return Guardian::query()->create($values);
    }

    /** @return array<string, mixed> */
    public function guardianPayload(Guardian $g): array
    {
        return [
            'id' => $g->id, 'name' => $g->name, 'relation' => $g->relation, 'relation_detail' => $g->relation_detail,
            'phone' => PhoneNumber::display($g->phone), 'cnic' => $g->cnic, 'occupation' => $g->occupation, 'address' => $g->address,
            'has_login' => $g->user_id !== null,
        ];
    }

    /** @return array<string, mixed> */
    public function childPayload(Student $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'status' => $s->status,
            'class' => $s->currentEnrollment?->label(),
        ];
    }

    /** Siblings for display. @return Collection<int, array<string, mixed>> */
    public function siblingsOf(Student $student): Collection
    {
        return $student->siblings()->map(fn (Student $s) => $this->childPayload($s));
    }
}
