<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Students\Student;
use App\Modules\Students\FeeProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** "Change fee" dialog: new amount/discount, effective date and a required reason → history. */
class FeeProfileController extends Controller
{
    public function update(Request $request, Student $student, FeeProfileService $fees): RedirectResponse
    {
        $data = $request->validate([
            'fee_head_id' => ['required', TenantRules::exists('fee_heads')],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'discount_type' => ['required', Rule::in(['none', 'percent', 'fixed'])],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:120'],
            'effective_from' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], ['reason.required' => 'Give a reason for the change (it is kept in the fee history).']);

        if ($data['discount_type'] === 'percent' && (float) $data['discount_value'] > 100) {
            throw ValidationException::withMessages(['discount_value' => 'A percentage discount cannot be more than 100%.']);
        }
        if ($data['discount_type'] === 'fixed' && (float) $data['discount_value'] > (float) $data['amount']) {
            throw ValidationException::withMessages(['discount_value' => 'The discount cannot be more than the fee.']);
        }

        $fees->set($student, $data, $data['reason'], $request->user());
        $this->toast('Fee updated and recorded in the fee history.');

        return back();
    }

    public function destroy(Request $request, Student $student, StudentFeeProfile $profile, FeeProfileService $fees): RedirectResponse
    {
        abort_unless($profile->student_id === $student->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $fees->remove($profile, $data['reason'], $request->user());
        $this->toast('Fee removed for this student. The change is in the fee history.');

        return back();
    }
}
