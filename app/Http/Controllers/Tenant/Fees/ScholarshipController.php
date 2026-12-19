<?php

namespace App\Http\Controllers\Tenant\Fees;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Fees\FeeHead;
use App\Models\Fees\Scholarship;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Students\Student;
use App\Modules\Students\FeeProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Scholarships are named discounts. Granting one to a student sets the
 * discount on their fee profile (with fee history); removing it clears it.
 */
class ScholarshipController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Scholarship::query()->create($this->validated($request));
        $this->toast('Scholarship added.');

        return back();
    }

    public function update(Request $request, Scholarship $scholarship): RedirectResponse
    {
        $scholarship->update($this->validated($request));
        $this->toast('Scholarship saved. Students who already have it keep their current discount until it is granted again.');

        return back();
    }

    public function destroy(Scholarship $scholarship): RedirectResponse
    {
        if (DB::table('student_scholarships')->where('scholarship_id', $scholarship->id)->exists()) {
            throw ValidationException::withMessages(['scholarship' => 'Students have this scholarship. Turn it off instead of deleting it.']);
        }
        $scholarship->delete();
        $this->toast('Scholarship deleted.');

        return back();
    }

    public function grant(Request $request, Student $student, FeeProfileService $profiles): RedirectResponse
    {
        $data = $request->validate(['scholarship_id' => ['required', 'integer', TenantRules::exists('scholarships')]]);
        $s = Scholarship::query()->where('is_active', true)->findOrFail($data['scholarship_id']);
        $heads = $s->fee_head_ids ?: FeeHead::query()->where('code', 'TUITION')->pluck('id')->all();
        $rows = StudentFeeProfile::query()->where('student_id', $student->id)->whereIn('fee_head_id', $heads)->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['scholarship' => "{$student->name} is not charged any of the fees this scholarship covers."]);
        }
        DB::transaction(function () use ($rows, $student, $s, $profiles, $request) {
            foreach ($rows as $p) {
                $profiles->set($student, ['fee_head_id' => $p->fee_head_id, 'amount' => $p->amount, 'discount_type' => $s->discount_type, 'discount_value' => $s->discount_value, 'discount_reason' => "Scholarship: {$s->name}"], "Scholarship granted: {$s->name}", $request->user());
            }
            DB::table('student_scholarships')->updateOrInsert(['student_id' => $student->id, 'scholarship_id' => $s->id], ['institution_id' => $student->institution_id, 'granted_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->toast("{$s->name} granted. It applies to invoices generated from now on.");

        return back();
    }

    public function revoke(Request $request, Student $student, Scholarship $scholarship, FeeProfileService $profiles): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:150']]);
        DB::transaction(function () use ($student, $scholarship, $profiles, $request) {
            foreach (StudentFeeProfile::query()->where('student_id', $student->id)->where('discount_reason', "Scholarship: {$scholarship->name}")->get() as $p) {
                $profiles->set($student, ['fee_head_id' => $p->fee_head_id, 'amount' => $p->amount, 'discount_type' => 'none'], "Scholarship removed: {$scholarship->name} — {$request->input('reason')}", $request->user());
            }
            DB::table('student_scholarships')->where('student_id', $student->id)->where('scholarship_id', $scholarship->id)->delete();
        });
        $this->toast('Scholarship removed.');

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'discount_type' => ['required', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['required', 'numeric', 'min:0.01', $request->input('discount_type') === 'percent' ? 'max:100' : 'max:9999999'],
            'fee_head_ids' => ['nullable', 'array'],
            'fee_head_ids.*' => ['integer', TenantRules::exists('fee_heads')],
            'is_active' => ['boolean'],
        ]);
    }
}
