<?php

namespace App\Modules\Communication;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Employee;
use App\Models\Students\StudentEnrollment;
use App\Support\LocalDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns an audience choice into recipients with their template variables.
 *
 * audience: type = parents | defaulters | staff | custom
 *   parents/defaulters: class_ids[], section_ids[] (empty = whole branch)
 *   defaulters: min_due
 *   staff: teachers_only
 *   custom: numbers (text, one per line or comma separated)
 *   one_per_phone: merge siblings so a parent gets one message
 */
class AudienceResolver
{
    public function __construct(private TenantContext $tenant) {}

    /** @return Collection<int, array{to: string, name: string|null, type: string, id: int|null, student_id: int|null, vars: array<string, string>}> */
    public function resolve(array $a): Collection
    {
        $school = $this->tenant->require()->name;
        $base = ['school_name' => $school, 'date' => LocalDate::today()->format('d M Y')];
        $type = $a['type'] ?? 'parents';

        if ($type === 'custom') {
            return collect(preg_split('/[\r\n,;]+/', (string) ($a['numbers'] ?? '')))
                ->map(fn ($n) => PhoneNumber::normalize($n))->filter()->unique()->values()
                ->map(fn ($to) => ['to' => $to, 'name' => null, 'type' => 'custom', 'id' => null, 'student_id' => null, 'vars' => $base + ['guardian_name' => 'Parent', 'name' => '']]);
        }

        if ($type === 'staff') {
            return Employee::query()->where('status', 'active')->whereNotNull('phone')
                ->when(! empty($a['teachers_only']), fn ($q) => $q->where('is_teacher', true))
                ->orderBy('name')->get(['id', 'name', 'phone'])
                ->map(fn ($e) => ['to' => PhoneNumber::normalize($e->phone), 'name' => $e->name, 'type' => 'employee', 'id' => $e->id, 'student_id' => null, 'vars' => $base + ['name' => $e->name, 'guardian_name' => $e->name]])
                ->filter(fn ($r) => $r['to'])->unique('to')->values();
        }

        $session = AcademicSession::current();
        if (! $session) {
            return collect();
        }
        $classIds = array_map('intval', (array) ($a['class_ids'] ?? []));
        $sectionIds = array_map('intval', (array) ($a['section_ids'] ?? []));
        $branchClassIds = SchoolClass::query()->when($classIds, fn ($q) => $q->whereIn('id', $classIds))->pluck('id');

        $enrollments = StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')
            ->whereIn('class_id', $branchClassIds)->when($sectionIds, fn ($q) => $q->whereIn('section_id', $sectionIds))
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')->where('status', 'active'))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')->with('guardians'), 'schoolClass', 'section'])
            ->get();

        $dues = collect();
        if ($type === 'defaulters') {
            $dues = DB::table('fee_invoices')->where('institution_id', $this->tenant->id())->whereIn('status', ['unpaid', 'partial'])
                ->whereIn('student_id', $enrollments->pluck('student_id'))
                ->when(! empty($a['overdue_only']), fn ($q) => $q->where('due_date', '<', LocalDate::today()->toDateString()))
                ->selectRaw('student_id, sum(total - paid) due')->groupBy('student_id')->pluck('due', 'student_id');
            $min = max(1, (float) ($a['min_due'] ?? 1));
            $enrollments = $enrollments->filter(fn ($e) => (float) ($dues[$e->student_id] ?? 0) >= $min);
        }

        $rows = $enrollments->sortBy(fn ($e) => sprintf('%05d|%s', $e->schoolClass?->numeric_level ?? 0, $e->student->name))->map(function ($e) use ($base, $dues) {
            $s = $e->student;
            $g = $s->primaryGuardian();
            $to = PhoneNumber::normalize($g?->phone) ?? PhoneNumber::normalize($s->phone);

            return ['to' => $to, 'name' => $g?->name ?? $s->name, 'type' => $g ? 'guardian' : 'student', 'id' => $g?->id ?? $s->id, 'student_id' => $s->id, 'vars' => $base + [
                'guardian_name' => $g?->name ?? 'Parent', 'student_name' => $s->name, 'father_name' => $s->father_name ?? '', 'admission_no' => $s->admission_no,
                'class' => $e->label(), 'fee_due' => number_format((float) ($dues[$s->id] ?? 0)),
            ]];
        })->filter(fn ($r) => $r['to'])->values();

        if (! empty($a['one_per_phone'])) {
            // One message per parent: join the children's names and add up dues.
            $rows = $rows->groupBy('to')->map(function (Collection $g) {
                $first = $g->first();
                if ($g->count() > 1) {
                    $first['vars']['student_name'] = $g->pluck('vars.student_name')->implode(' & ');
                    $first['vars']['class'] = $g->pluck('vars.class')->unique()->implode(', ');
                    $first['vars']['fee_due'] = number_format($g->sum(fn ($r) => (float) str_replace(',', '', $r['vars']['fee_due'])));
                }

                return $first;
            })->values();
        }

        return $rows;
    }
}
