<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeHead;
use App\Models\Fees\Scholarship;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Basic fee structure: fee heads and each class's default amounts per session.
 * Defaults only pre-fill a new student's fee profile; they never change existing students.
 */
class FeeStructureController extends Controller
{
    public function index(Request $request): Response
    {
        FeeHead::ensureDefaults();
        $sessions = AcademicSession::query()->orderByDesc('starts_on')->get(['id', 'name', 'is_current']);
        $session = $sessions->firstWhere('id', $request->integer('session')) ?? $sessions->firstWhere('is_current', true) ?? $sessions->first();

        $defaults = $session ? ClassFeeDefault::query()->where('session_id', $session->id)->get() : collect();

        return Inertia::render('tenant/fees/structure', [
            'sessions' => $sessions,
            'session' => $session?->only(['id', 'name']),
            'heads' => FeeHead::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'code', 'frequency', 'is_active', 'is_refundable']),
            'frequencies' => FeeHead::FREQUENCIES,
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']),
            'amounts' => $defaults->mapWithKeys(fn ($d) => [$d->class_id.'-'.$d->fee_head_id => (float) $d->amount]),
            'canEdit' => $request->user()->hasPermission('fees.structure.edit'),
            'scholarships' => Scholarship::query()->orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'discount_type' => $s->discount_type, 'discount_value' => (float) $s->discount_value, 'fee_head_ids' => $s->fee_head_ids ?? [], 'is_active' => $s->is_active, 'label' => $s->label(), 'students' => DB::table('student_scholarships')->where('scholarship_id', $s->id)->count()]),
        ]);
    }

    public function storeHead(Request $request): RedirectResponse
    {
        $data = $this->validateHead($request);
        FeeHead::query()->create([...$data, 'sort_order' => (int) FeeHead::query()->max('sort_order') + 1]);
        $this->toast('Fee head added.');

        return back();
    }

    public function updateHead(Request $request, FeeHead $head): RedirectResponse
    {
        $head->update($this->validateHead($request, $head));
        $this->toast('Fee head saved.');

        return back();
    }

    public function destroyHead(FeeHead $head): RedirectResponse
    {
        if (DB::table('student_fee_profiles')->where('fee_head_id', $head->id)->exists()) {
            throw ValidationException::withMessages(['head' => 'Students are charged this fee head. Turn it off instead of deleting it.']);
        }
        $head->delete();
        $this->toast('Fee head deleted.');

        return back();
    }

    public function saveDefaults(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer', TenantRules::exists('academic_sessions')],
            'amounts' => ['array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $classIds = SchoolClass::query()->pluck('id')->flip();
        $headIds = FeeHead::query()->pluck('id')->flip();

        DB::transaction(function () use ($data, $classIds, $headIds) {
            foreach ($data['amounts'] ?? [] as $key => $amount) {
                [$classId, $headId] = array_map('intval', explode('-', (string) $key) + [0, 0]);
                if (! isset($classIds[$classId], $headIds[$headId])) {
                    continue; // never trust ids we did not issue
                }
                $where = ['session_id' => $data['session_id'], 'class_id' => $classId, 'fee_head_id' => $headId];
                if ($amount === null || $amount === '') {
                    ClassFeeDefault::query()->where($where)->delete();
                } else {
                    ClassFeeDefault::query()->updateOrCreate($where, ['amount' => round((float) $amount, 2)]);
                }
            }
        });
        $this->toast('Class fees saved. They will pre-fill new admissions; existing students keep their own fees.');

        return back();
    }

    private function validateHead(Request $request, ?FeeHead $head = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', TenantRules::unique('fee_heads', 'code', $head?->id)],
            'frequency' => ['required', Rule::in(array_keys(FeeHead::FREQUENCIES))],
            'is_active' => ['boolean'],
            'is_refundable' => ['boolean'],
        ]);
        $data['code'] = strtoupper($data['code']);

        return $data;
    }
}
