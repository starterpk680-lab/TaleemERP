<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\Section;
use App\Models\Students\Student;
use App\Modules\Students\StudentLifecycle;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Inactive / reactivate / withdraw / transfer — always with a reason and date. */
class StatusController extends Controller
{
    public function __construct(private StudentLifecycle $lifecycle) {}

    public function update(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['inactive', 'reactivate', 'withdraw', 'transfer_out', 'transfer_branch'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'date' => ['required', 'date', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'school' => ['required_if:action,transfer_out', 'nullable', 'string', 'max:150'],
            'section_id' => ['required_if:action,transfer_branch', 'nullable', 'integer'],
        ]);
        $u = $request->user();
        $need = in_array($data['action'], ['transfer_out', 'transfer_branch'], true) ? 'students.transfer' : 'students.withdraw';
        abort_unless($u->hasPermission($need), 403);

        match ($data['action']) {
            'inactive' => $student->status === 'active' ? $this->lifecycle->setInactive($student, $data['reason'], $data['date'], $u) : throw ValidationException::withMessages(['action' => 'Only active students can be marked inactive.']),
            'reactivate' => $student->status !== 'active' ? $this->lifecycle->reactivate($student, $data['reason'], $data['date'], $u) : null,
            'withdraw' => in_array($student->status, ['active', 'inactive'], true) ? $this->lifecycle->withdraw($student, $data['reason'], $data['date'], $u) : throw ValidationException::withMessages(['action' => 'This student has already left.']),
            'transfer_out' => $this->lifecycle->transferOut($student, $data['school'], $data['reason'], $data['date'], $u),
            'transfer_branch' => $this->lifecycle->transferBranch($student, $this->targetSection($request, (int) $data['section_id']), $data['reason'], $data['date'], $u),
        };

        $this->toast(match ($data['action']) {
            'inactive' => "{$student->name} marked inactive.", 'reactivate' => "{$student->name} is active again.", 'withdraw' => "{$student->name} withdrawn. The record and history are kept.",
            'transfer_out' => "{$student->name} transferred out.", 'transfer_branch' => "{$student->name} moved to the other branch.",
        });

        return $data['action'] === 'transfer_branch'
            ? redirect()->route('tenant.students.index', ['institution' => app(TenantContext::class)->require()->slug])
            : back();
    }

    /** A section in another branch the user can access. */
    private function targetSection(Request $request, int $sectionId): Section
    {
        $branchIds = $request->user()->accessibleBranches()->pluck('id');
        $section = Section::query()->whereKey($sectionId)->whereHas('schoolClass', fn ($q) => $q->withoutGlobalScope('branch')->whereIn('branch_id', $branchIds))->first();

        return $section ?? throw ValidationException::withMessages(['section_id' => 'Choose a class and section in a branch you can access.']);
    }
}
