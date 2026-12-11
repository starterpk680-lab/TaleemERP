<?php

namespace App\Http\Controllers\Tenant\Hr;

use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Hr\LeaveApplication;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Payslip;
use App\Modules\Hr\LeaveService;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

/**
 * Leave applications. Approvers see everyone in the branch; other staff see
 * their own applications, balances and finalized payslips ("My leave & pay").
 */
class LeaveController extends Controller
{
    public function __construct(private TenantContext $tenant, private LeaveService $leave) {}

    public function index(Request $request): Response|JsonResponse
    {
        LeaveType::ensureDefaults();
        $u = $request->user();
        $approver = $u->is_owner || $u->hasPermission('leave.approve');
        $me = $u->employee;
        $status = (string) $request->query('status', $approver ? 'pending' : 'all');
        $year = $request->integer('year') ?: LocalDate::today()->year;

        $q = LeaveApplication::query()
            ->when(! $approver, fn ($w) => $w->where('employee_id', $me?->id ?? 0))
            ->whereHas('employee') // employee in this branch
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->whereYear('from_date', $year)
            ->with(['employee:id,name,employee_no,designation', 'type:id,name,is_paid', 'decider:id,name', 'applicant:id,name'])
            ->orderByDesc('from_date')->limit(300);

        return $this->respondPage($request, 'tenant/hr/leave', [
            'items' => $q->get()->map(fn (LeaveApplication $l) => [
                'id' => $l->id, 'employee' => $l->employee?->only(['id', 'name', 'employee_no', 'designation']), 'type' => $l->type?->name, 'paid' => $l->type?->is_paid,
                'from' => $l->from_date->toDateString(), 'to' => $l->to_date->toDateString(), 'days' => $l->days, 'half_day' => $l->half_day, 'reason' => $l->reason,
                'status' => $l->status, 'decided_by' => $l->decider?->name, 'decision_note' => $l->decision_note, 'applied_by' => $l->applicant?->name, 'created_at' => $l->created_at?->toIso8601String(),
                'mine' => $me && $l->employee_id === $me->id,
            ]),
            'filters' => ['status' => $status, 'year' => $year],
            'pendingCount' => $approver ? LeaveApplication::query()->where('status', 'pending')->whereHas('employee')->count() : 0,
            'types' => LeaveType::query()->orderBy('id')->get(['id', 'name', 'days_per_year', 'is_paid', 'is_active']),
            'employees' => $approver ? Employee::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_no']) : [],
            'me' => $me ? [
                'id' => $me->id, 'name' => $me->name,
                'balance' => array_values($this->leave->balance($me, $year)),
                'payslips' => Payslip::query()->where('employee_id', $me->id)->whereHas('run', fn ($r) => $r->withoutGlobalScope('branch')->where('status', 'finalized'))->with(['run' => fn ($r) => $r->withoutGlobalScope('branch')])->latest('id')->limit(12)->get()
                    ->map(fn ($p) => ['id' => $p->id, 'run_id' => $p->run_id, 'period' => $p->run->period, 'net' => (float) $p->net, 'status' => $p->status]),
            ] : null,
            'can' => ['approve' => $approver, 'apply' => $u->is_owner || $u->hasPermission('leave.apply'), 'types' => $u->is_owner || $u->hasPermission('leave.approve')],
            'today' => LocalDate::today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $u = $request->user();
        $approver = $u->is_owner || $u->hasPermission('leave.approve');
        if (! $approver) {
            $request->request->remove('employee_id'); // staff apply only for themselves
        }
        $data = $request->validate([
            'employee_id' => [Rule::requiredIf($approver && ! $u->employee), 'nullable', 'integer', TenantRules::exists('employees')],
            'leave_type_id' => ['required', 'integer', TenantRules::exists('leave_types')],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'half_day' => ['boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], ['to_date.after_or_equal' => 'The last day must be on or after the first day.']);
        // Only approvers may apply on someone else's behalf; never trust the posted employee otherwise.
        $employee = $approver && ! empty($data['employee_id']) ? Employee::query()->findOrFail($data['employee_id']) : ($u->employee ?? abort(403, 'Your login is not linked to a staff record.'));
        $application = $this->leave->apply($employee, $data, $u);
        if ($approver && $request->boolean('approve_now')) {
            $this->leave->decide($application, true, 'Approved when entered', $u);
        }

        return $this->respondDone($request, $application->fresh()->status === 'approved' ? 'Leave recorded and approved.' : 'Leave application sent for approval.', ['id' => $application->id], status: 201);
    }

    public function decide(Request $request, LeaveApplication $leave): RedirectResponse|JsonResponse
    {
        abort_unless(Employee::query()->whereKey($leave->employee_id)->exists(), 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['required_if:decision,reject', 'nullable', 'string', 'max:255']], ['note.required_if' => 'Give a reason for rejecting.']);
        $this->leave->decide($leave, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return $this->respondDone($request, $data['decision'] === 'approve' ? 'Leave approved and marked in staff attendance.' : 'Leave rejected.');
    }

    public function cancel(Request $request, LeaveApplication $leave): RedirectResponse|JsonResponse
    {
        $u = $request->user();
        $approver = $u->is_owner || $u->hasPermission('leave.approve');
        $own = $u->employee && $u->employee->id === $leave->employee_id;
        abort_unless($approver || ($own && $leave->status === 'pending'), 403);
        abort_unless(Employee::query()->whereKey($leave->employee_id)->exists(), 404);
        $this->leave->cancel($leave, $u);

        return $this->respondDone($request, 'Leave cancelled.');
    }

    public function saveType(Request $request, ?LeaveType $type = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'days_per_year' => ['required', 'integer', 'between:0,365'],
            'is_paid' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $type ? $type->update($data) : LeaveType::query()->create($data);
        $this->toast('Leave type saved.');

        return back();
    }
}
