<?php

namespace App\Http\Controllers\Tenant\Fees;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeHead;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Modules\Students\FeeProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Raise or lower many students' fees at once, like a salary increment: each student's own fee
 * changes by the same rupees or percent (2,000 + 1,000 = 3,000; 3,000 + 1,000 = 4,000).
 * Discounts stay as they are; students can be left out or given their own amount; history is kept.
 */
class FeeIncreaseController extends Controller
{
    private const MAX_ROWS = 3000;

    public function index(): Response
    {
        FeeHead::ensureDefaults();
        $sessions = AcademicSession::query()->orderByDesc('starts_on')->get(['id', 'name', 'is_current']);

        return Inertia::render('tenant/fees/increase', [
            'sessions' => $sessions,
            'sessionId' => ($sessions->firstWhere('is_current', true) ?? $sessions->first())?->id,
            'heads' => FeeHead::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'frequency']),
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $d = $this->rules($request);
        $rows = $this->rows($d);
        if ($rows->count() > self::MAX_ROWS) {
            throw ValidationException::withMessages(['class_ids' => 'Too many students at once ('.$rows->count().'). Choose fewer classes.']);
        }
        $charged = $rows->whereNotNull('current');

        return response()->json([
            'rows' => $charged->values(),
            'not_charged' => $rows->whereNull('current')->count(),
            'classes' => $this->classDefaults($d)->values(),
        ]);
    }

    public function apply(Request $request, FeeProfileService $fees): JsonResponse
    {
        $d = $this->rules($request, true);
        $wanted = collect($d['students'])->mapWithKeys(fn ($r) => [(int) $r['id'] => round((float) $r['amount'], 2)]);
        // Only students that the server itself finds in these classes and charged this fee.
        $rows = $this->rows($d)->whereNotNull('current')->keyBy('id');
        $unknown = $wanted->keys()->diff($rows->keys());
        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages(['students' => 'Some students are no longer in these classes or not charged this fee. Press Preview again.']);
        }
        $reason = trim($d['reason']);
        $changed = 0;
        DB::transaction(function () use ($d, $wanted, $fees, $reason, $request, &$changed) {
            $profiles = StudentFeeProfile::query()->where('fee_head_id', $d['fee_head_id'])->whereIn('student_id', $wanted->keys())->get()->keyBy('student_id');
            $students = Student::query()->whereIn('id', $wanted->keys())->get()->keyBy('id');
            foreach ($wanted as $id => $amount) {
                $p = $profiles[$id] ?? null;
                if (! $p || ! isset($students[$id]) || round((float) $p->amount, 2) === $amount) {
                    continue;
                }
                $fees->set($students[$id], [
                    'fee_head_id' => $p->fee_head_id, 'amount' => $amount, 'discount_type' => $p->discount_type, 'discount_value' => $p->discount_value,
                    'discount_reason' => $p->discount_reason, 'effective_from' => $d['effective_from'],
                ], $reason, $request->user());
                $changed++;
            }
            if ($d['update_class_fee'] ?? false) {
                foreach ($this->classDefaults($d) as $c) {
                    if ($c['current'] !== null) {
                        ClassFeeDefault::query()->where(['session_id' => $d['session_id'], 'class_id' => $c['id'], 'fee_head_id' => $d['fee_head_id']])->update(['amount' => $c['new']]);
                    }
                }
            }
        });
        $msg = $changed === 0 ? 'No fees changed.' : "Fees changed for {$changed} ".str('student')->plural($changed).'. Bills made from now on use the new amounts.';
        $this->toast($msg);

        return response()->json(['changed' => $changed, 'message' => $msg]);
    }

    private function rules(Request $request, bool $apply = false): array
    {
        return $request->validate([
            'session_id' => ['required', 'integer', TenantRules::exists('academic_sessions')],
            'fee_head_id' => ['required', 'integer', TenantRules::exists('fee_heads')],
            'class_ids' => ['present', 'array', 'max:100'],
            'class_ids.*' => ['integer', TenantRules::exists('classes')],
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'unit' => ['required', Rule::in(['rs', 'percent'])],
            'value' => ['required', 'numeric', 'gt:0', $request->input('unit') === 'percent' ? 'max:500' : 'max:9999999'],
            'round_to' => ['required', 'integer', Rule::in([1, 10, 50, 100])],
            ...($apply ? [
                'students' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
                'students.*.id' => ['required', 'integer', 'distinct'],
                'students.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
                'effective_from' => ['required', 'date'],
                'reason' => ['required', 'string', 'max:255'],
                'update_class_fee' => ['boolean'],
            ] : []),
        ], ['value.gt' => 'Enter how much to change the fee by.', 'students.required' => 'Tick at least one student.']);
    }

    /** The new amount for a current amount. */
    public static function changed(float $current, array $d): float
    {
        $v = (float) $d['value'];
        $by = $d['unit'] === 'percent' ? $current * $v / 100 : $v;
        $new = $d['direction'] === 'increase' ? $current + $by : $current - $by;
        $step = max(1, (int) $d['round_to']);

        return (float) max(0, round($new / $step) * $step);
    }

    /** Students in the chosen classes with their current and proposed fee for the head. */
    private function rows(array $d): Collection
    {
        $enrollments = StudentEnrollment::query()->where('session_id', $d['session_id'])->where('status', 'active')
            ->whereHas('student', fn ($s) => $s->where('status', 'active'))
            ->when($d['class_ids'] !== [], fn ($q) => $q->whereIn('class_id', $d['class_ids']))
            ->with(['student:id,name,admission_no,father_name', 'schoolClass:id,name', 'section:id,name'])
            ->limit(self::MAX_ROWS + 1)->get();
        $profiles = StudentFeeProfile::query()->where('fee_head_id', $d['fee_head_id'])->whereIn('student_id', $enrollments->pluck('student_id'))->get()->keyBy('student_id');

        return $enrollments->map(function ($e) use ($profiles, $d) {
            $p = $profiles[$e->student_id] ?? null;
            $current = $p ? (float) $p->amount : null;
            $new = $current === null ? null : self::changed($current, $d);

            return [
                'id' => $e->student_id, 'name' => $e->student?->name, 'father_name' => $e->student?->father_name, 'admission_no' => $e->student?->admission_no,
                'class' => trim(($e->schoolClass?->name ?? '').($e->section ? ' '.$e->section->name : '')), 'class_order' => $e->class_id,
                'current' => $current, 'new' => $new, 'discount' => $p?->discountLabel(), 'discount_reason' => $p?->discount_reason, 'discount_type' => $p?->discount_type ?? 'none', 'discount_value' => (float) ($p?->discount_value ?? 0),
                'net_current' => $p?->net(), 'net_new' => $p ? (new StudentFeeProfile(['amount' => $new, 'discount_type' => $p->discount_type, 'discount_value' => $p->discount_value]))->net() : null,
            ];
        })->sortBy([['class_order', 'asc'], ['name', 'asc']])->values();
    }

    /** The class fee (for new admissions) before and after, for the chosen classes. */
    private function classDefaults(array $d): Collection
    {
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->when($d['class_ids'] !== [], fn ($q) => $q->whereIn('id', $d['class_ids']))->get(['id', 'name']);
        $amounts = ClassFeeDefault::query()->where('session_id', $d['session_id'])->where('fee_head_id', $d['fee_head_id'])->pluck('amount', 'class_id');

        return $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'current' => isset($amounts[$c->id]) ? (float) $amounts[$c->id] : null,
            'new' => isset($amounts[$c->id]) ? self::changed((float) $amounts[$c->id], $d) : null]);
    }
}
