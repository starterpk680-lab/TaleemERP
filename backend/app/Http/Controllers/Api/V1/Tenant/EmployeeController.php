<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\SalaryStructure;
use App\Services\AuditLogService;
use App\Services\SalaryCalculationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly SalaryCalculationService $salaryCalc,
        private readonly AuditLogService $audit
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $query = Employee::with(['branch', 'currentSalary']);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }
        if ($status = $request->query('lifecycle_status')) {
            $query->where('lifecycle_status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%");
            });
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function store(Request $request): JsonResponse
    {
        $institution = app('current_institution');
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        Branch::where('id', $branchId)->firstOrFail();

        $validated = $request->validate([
            'is_draft' => ['boolean'],
            'employee_code' => ['nullable', 'string', 'max:60'],
            'category' => ['required', 'in:teaching,administrative,accounting,reception,security,support,other'],
            'full_name' => ['required', 'string', 'max:160'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'gender' => ['required', 'in:male,female,other'],
            'dob' => ['nullable', 'date'],
            'cnic' => ['nullable', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'current_address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'designation' => ['required', 'string', 'max:100'],
            'employment_type' => ['required', 'in:permanent,contract,part_time,hourly'],
            'lifecycle_status' => ['in:joining,probation,confirmation,resignation,termination,rejoining'],
            'joining_date' => ['required', 'date'],
            'qualification.highest_qualification' => ['nullable', 'string', 'max:120'],
            'qualification.degree' => ['nullable', 'string', 'max:120'],
            'qualification.institution_name' => ['nullable', 'string', 'max:180'],
            'qualification.experience_years' => ['nullable', 'integer', 'min:0'],
            'salary.basic_salary' => ['required', 'numeric', 'min:0'],
            'salary.house_allowance' => ['numeric', 'min:0'],
            'salary.medical_allowance' => ['numeric', 'min:0'],
            'salary.transport_allowance' => ['numeric', 'min:0'],
            'salary.other_allowances' => ['numeric', 'min:0'],
            'salary.bonuses' => ['numeric', 'min:0'],
            'salary.tax_deduction' => ['numeric', 'min:0'],
            'salary.provident_fund' => ['numeric', 'min:0'],
            'salary.advance_deduction' => ['numeric', 'min:0'],
            'salary.loan_deduction' => ['numeric', 'min:0'],
            'salary.other_deductions' => ['numeric', 'min:0'],
            'salary.payment_frequency' => ['in:monthly,biweekly,hourly'],
            'salary.payment_method' => ['in:bank_transfer,cash,jazzcash,easypaisa'],
            'salary.effective_from' => ['required', 'date'],
        ]);

        $employee = DB::transaction(function () use ($validated, $institution, $branchId, $request) {
            $code = $validated['employee_code'] ?: ('EMP-'.random_int(1000, 9999));

            $employee = Employee::create([
                'branch_id' => $branchId,
                'employee_code' => $code,
                'category' => $validated['category'],
                'full_name' => $validated['full_name'],
                'father_name' => $validated['father_name'] ?? null,
                'gender' => $validated['gender'],
                'dob' => $validated['dob'] ?? null,
                'cnic' => $validated['cnic'] ?? null,
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? null,
                'current_address' => $validated['current_address'] ?? null,
                'city' => $validated['city'] ?? null,
                'department' => $validated['department'] ?? null,
                'designation' => $validated['designation'],
                'employment_type' => $validated['employment_type'],
                'lifecycle_status' => $validated['lifecycle_status'] ?? 'joining',
                'joining_date' => $validated['joining_date'],
                'is_draft' => !empty($validated['is_draft']),
                'is_active' => empty($validated['is_draft']),
            ]);

            if (!empty($validated['qualification'])) {
                EmployeeQualification::create([
                    'employee_id' => $employee->id,
                    ...$validated['qualification'],
                ]);
            }

            $salaryData = $validated['salary'];
            $computed = $this->salaryCalc->compute($salaryData);

            SalaryStructure::create([
                'branch_id' => $branchId,
                'employee_id' => $employee->id,
                ...$salaryData,
                ...$computed,
                'is_current' => true,
            ]);

            $this->audit->record('create', 'Employee', $employee->id, null, $employee->toArray(), $institution->id, $branchId, $request);

            return $employee;
        });

        return response()->json([
            'message' => 'Employee registered successfully.',
            'data' => $employee->load(['branch', 'qualifications', 'currentSalary']),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $employee = Employee::with(['branch', 'qualifications', 'salaryStructures', 'documents'])->findOrFail($id);

        return response()->json(['data' => $employee]);
    }

    public function updateLifecycle(Request $request, int $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);
        $validated = $request->validate([
            'lifecycle_status' => ['required', 'in:joining,probation,confirmation,resignation,termination,rejoining'],
        ]);

        $old = $employee->lifecycle_status;
        $isActive = !in_array($validated['lifecycle_status'], ['resignation', 'termination'], true);
        $employee->update([
            'lifecycle_status' => $validated['lifecycle_status'],
            'is_active' => $isActive,
        ]);

        $this->audit->record('update', 'EmployeeLifecycle', $employee->id, ['lifecycle_status' => $old], $validated, $employee->institution_id, $employee->branch_id, $request);

        return response()->json(['message' => 'Employee lifecycle updated.', 'data' => $employee->fresh()]);
    }

    // Preserves historical salary agreements (never overwrites old records)
    public function reviseSalary(Request $request, int $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);
        $validated = $request->validate([
            'basic_salary' => ['required', 'numeric', 'min:0'],
            'house_allowance' => ['numeric', 'min:0'],
            'medical_allowance' => ['numeric', 'min:0'],
            'transport_allowance' => ['numeric', 'min:0'],
            'other_allowances' => ['numeric', 'min:0'],
            'bonuses' => ['numeric', 'min:0'],
            'tax_deduction' => ['numeric', 'min:0'],
            'provident_fund' => ['numeric', 'min:0'],
            'advance_deduction' => ['numeric', 'min:0'],
            'loan_deduction' => ['numeric', 'min:0'],
            'other_deductions' => ['numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'revision_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $computed = $this->salaryCalc->compute($validated);

        $newStructure = DB::transaction(function () use ($employee, $validated, $computed, $request) {
            SalaryStructure::where('employee_id', $employee->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'effective_to' => Carbon::parse($validated['effective_from'])->subDay()->toDateString(),
                ]);

            $created = SalaryStructure::create([
                'branch_id' => $employee->branch_id,
                'employee_id' => $employee->id,
                ...$validated,
                ...$computed,
                'is_current' => true,
            ]);

            $this->audit->record('create', 'SalaryRevision', $created->id, null, $created->toArray(), $employee->institution_id, $employee->branch_id, $request);

            return $created;
        });

        return response()->json(['message' => 'Salary revised while preserving history.', 'data' => $newStructure], 201);
    }
}
