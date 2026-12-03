<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\SalaryAdvance;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function index(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $payrolls = Payroll::with('items.employee:id,full_name,employee_code,designation')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('payroll_month')
            ->paginate(12);

        return response()->json($payrolls);
    }

    public function generateMonth(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $existing = Payroll::where('payroll_month', $validated['payroll_month'])
            ->where('branch_id', $branchId)
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Payroll for this month already exists.'], 422);
        }

        $employees = Employee::with('currentSalary')
            ->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $payroll = DB::transaction(function () use ($employees, $validated, $branchId, $request) {
            $payroll = Payroll::create([
                'branch_id' => $branchId,
                'payroll_month' => $validated['payroll_month'],
                'status' => 'draft',
            ]);

            $totalGross = 0;
            $totalDed = 0;
            $totalNet = 0;

            foreach ($employees as $emp) {
                $sal = $emp->currentSalary;
                if (!$sal) {
                    continue;
                }

                $pendingAdvance = (float) SalaryAdvance::where('employee_id', $emp->id)
                    ->where('status', 'pending')
                    ->sum('amount');

                $allowances = (float) $sal->house_allowance + (float) $sal->medical_allowance + (float) $sal->transport_allowance + (float) $sal->other_allowances;
                $otherDed = (float) $sal->tax_deduction + (float) $sal->provident_fund + (float) $sal->loan_deduction + (float) $sal->other_deductions;
                $gross = (float) $sal->gross_salary;
                $net = max(0, round($gross - $otherDed - $pendingAdvance, 2));

                PayrollItem::create([
                    'payroll_id' => $payroll->id,
                    'employee_id' => $emp->id,
                    'salary_structure_id' => $sal->id,
                    'slip_no' => 'SLIP-'.str_replace('-', '', $validated['payroll_month']).'-'.$emp->id,
                    'basic_salary' => $sal->basic_salary,
                    'total_allowances' => $allowances,
                    'bonuses' => $sal->bonuses,
                    'attendance_deduction' => 0,
                    'advance_loan_deduction' => $pendingAdvance,
                    'other_deductions' => $otherDed,
                    'gross_salary' => $gross,
                    'net_salary' => $net,
                    'payment_status' => 'pending',
                ]);

                $totalGross += $gross;
                $totalDed += ($otherDed + $pendingAdvance);
                $totalNet += $net;
            }

            $payroll->update([
                'total_gross_pkr' => $totalGross,
                'total_deductions_pkr' => $totalDed,
                'total_net_pkr' => $totalNet,
            ]);

            $this->audit->record('create', 'Payroll', $payroll->id, null, $payroll->toArray(), $payroll->institution_id, $branchId, $request);

            return $payroll;
        });

        return response()->json([
            'message' => 'Monthly payroll snapshot generated.',
            'data' => $payroll->load('items.employee'),
        ], 201);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $payroll = Payroll::findOrFail($id);
        if ($payroll->status !== 'draft') {
            return response()->json(['message' => 'Payroll already approved or paid.'], 422);
        }

        $payroll->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => Carbon::now(),
        ]);

        return response()->json(['message' => 'Payroll approved.', 'data' => $payroll]);
    }

    public function markPaid(Request $request, int $id): JsonResponse
    {
        $payroll = Payroll::findOrFail($id);
        if ($payroll->status === 'paid') {
            return response()->json(['message' => 'Payroll already paid.'], 422);
        }

        DB::transaction(function () use ($payroll) {
            $payroll->update(['status' => 'paid', 'paid_at' => Carbon::now()]);
            PayrollItem::where('payroll_id', $payroll->id)->update(['payment_status' => 'paid']);
            $empIds = PayrollItem::where('payroll_id', $payroll->id)->pluck('employee_id');
            SalaryAdvance::whereIn('employee_id', $empIds)->where('status', 'pending')->update(['status' => 'deducted']);
        });

        return response()->json(['message' => 'Payroll marked paid & salary slips finalized.', 'data' => $payroll->fresh()]);
    }

    public function storeAdvance(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
            'issued_date' => ['required', 'date'],
        ]);

        $advance = SalaryAdvance::create([
            ...$validated,
            'branch_id' => $branchId,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Salary advance recorded.', 'data' => $advance], 201);
    }
}
