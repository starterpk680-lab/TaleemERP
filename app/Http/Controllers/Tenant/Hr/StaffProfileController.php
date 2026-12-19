<?php

namespace App\Http\Controllers\Tenant\Hr;

use App\Core\Files\FileStorage;
use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Attendance\StaffAttendance;
use App\Models\Employee;
use App\Models\Hr\EmployeeDocument;
use App\Models\Hr\Payslip;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryComponent;
use App\Models\Hr\SalaryPayment;
use App\Modules\Hr\LeaveService;
use App\Modules\Hr\PayrollService;
use App\Modules\Hr\SalaryService;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Staff profile: details, salary, documents, attendance, leave, advances and payslips. */
class StaffProfileController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function show(Request $request, Employee $employee, SalaryService $salary, LeaveService $leave, PayrollService $payroll): Response
    {
        $u = $request->user();
        $can = fn (string $p) => $u->is_owner || $u->hasPermission($p);
        $hasPayroll = $this->tenant->require()->hasModule('payroll');
        $seeSalary = $hasPayroll && $can('employees.salary.view');
        $employee->load(['photo', 'user:id,name,email,username,status', 'documents.file']);
        $year = LocalDate::today()->year;
        $month = LocalDate::today()->startOfMonth();

        $att = StaffAttendance::query()->where('employee_id', $employee->id)->whereBetween('date', [$month->subMonths(5)->toDateString(), LocalDate::today()->toDateString()])->get(['date', 'status']);

        return Inertia::render('tenant/staff/show', [
            'employee' => [
                ...$employee->only(['id', 'employee_no', 'name', 'father_name', 'gender', 'cnic', 'email', 'designation', 'department', 'employment_type', 'qualification', 'address', 'is_teacher', 'status', 'emergency_contact_name', 'salary_method', 'bank_name', 'bank_account_title']),
                'phone' => PhoneNumber::display($employee->phone), 'alt_phone' => PhoneNumber::display($employee->alt_phone), 'emergency_contact_phone' => PhoneNumber::display($employee->emergency_contact_phone),
                'raw' => ['phone' => $employee->phone ? PhoneNumber::display($employee->phone) : '', 'alt_phone' => PhoneNumber::display($employee->alt_phone) ?? '', 'emergency_contact_phone' => PhoneNumber::display($employee->emergency_contact_phone) ?? ''],
                'bank_account_no' => $seeSalary ? $employee->bank_account_no : ($employee->bank_account_no ? '••••'.substr($employee->bank_account_no, -4) : null),
                'date_of_birth' => $employee->date_of_birth?->toDateString(), 'joining_date' => $employee->joining_date?->toDateString(), 'leaving_date' => $employee->leaving_date?->toDateString(),
                'photo' => $employee->photoUrl(),
                'user' => $employee->user ? ['login' => $employee->user->email ?? $employee->user->username, 'status' => $employee->user->status] : null,
            ],
            'documents' => $employee->documents->map(fn (EmployeeDocument $d) => ['id' => $d->id, 'title' => $d->title, 'type' => $d->type, 'url' => $d->file ? route('files.show', ['uuid' => $d->file->uuid]) : null, 'size' => $d->file?->size, 'created_at' => $d->created_at?->toIso8601String()]),
            'documentTypes' => Employee::DOCUMENT_TYPES,
            'attendance' => [
                'months' => $att->groupBy(fn ($r) => $r->date->format('Y-m'))->map(fn ($g, $m) => ['month' => $m, ...$g->countBy('status')->all(), 'total' => $g->count()])->sortKeysDesc()->values(),
            ],
            'salary' => $seeSalary ? [
                ...$salary->structure($employee),
                'components' => SalaryComponent::query()->orderBy('sort_order')->get(['id', 'name', 'type', 'calc', 'default_value', 'is_active']),
                'values' => $employee->salaryComponents()->pluck('value', 'component_id'),
                'history' => $employee->salaryHistory()->with('user:id,name')->limit(50)->get()->map(fn ($h) => ['id' => $h->id, 'change' => $h->change, 'old' => $h->old_value !== null ? (float) $h->old_value : null, 'new' => $h->new_value !== null ? (float) $h->new_value : null, 'effective_from' => $h->effective_from->toDateString(), 'reason' => $h->reason, 'by' => $h->user?->name, 'at' => $h->created_at?->toIso8601String()]),
                'advances' => SalaryAdvance::query()->where('employee_id', $employee->id)->latest('given_on')->get()->map(fn ($a) => ['id' => $a->id, 'amount' => (float) $a->amount, 'given_on' => $a->given_on->toDateString(), 'installment' => (float) $a->installment, 'start_period' => $a->start_period, 'status' => $a->status, 'remaining' => $a->remaining(), 'reason' => $a->reason]),
                'outstanding' => $payroll->outstandingAdvance($employee),
                'payslips' => Payslip::query()->where('employee_id', $employee->id)->with('run:id,period,status')->latest('id')->limit(24)->get()->map(fn ($p) => ['id' => $p->id, 'period' => $p->run?->period, 'run_id' => $p->run_id, 'run_status' => $p->run?->status, 'gross' => (float) $p->gross, 'net' => (float) $p->net, 'paid' => (float) $p->paid, 'status' => $p->status]),
                'payments' => SalaryPayment::query()->where('employee_id', $employee->id)->latest('paid_on')->limit(24)->get()->map(fn ($p) => ['id' => $p->id, 'amount' => (float) $p->amount, 'paid_on' => $p->paid_on->toDateString(), 'method' => $p->method, 'status' => $p->status]),
            ] : null,
            'leave' => $hasPayroll && ($can('leave.view') || $can('leave.approve')) ? ['year' => $year, 'balance' => array_values($leave->balance($employee, $year))] : null,
            'can' => [
                'edit' => $can('employees.edit'), 'documents' => $can('employees.edit'), 'salaryEdit' => $seeSalary && $can('employees.salary.edit'),
                'leave' => $hasPayroll && $can('leave.approve'),
            ],
            'types' => Employee::TYPES, 'statuses' => Employee::STATUSES, 'genders' => Employee::GENDERS,
        ]);
    }

    public function photo(Request $request, Employee $employee, FileStorage $files): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'max:2048']]);
        $employee->forceFill(['photo_file_id' => $files->store($request->file('photo'), 'image', 'photo')->id])->save();
        $this->toast('Photo updated.');

        return back();
    }

    public function storeDocument(Request $request, Employee $employee, FileStorage $files, PlanLimits $limits): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Employee::DOCUMENT_TYPES))],
            'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);
        $limits->assertCanStore($this->tenant->require(), $request->file('file')->getSize(), 'file');
        EmployeeDocument::query()->create(['employee_id' => $employee->id, 'title' => $data['title'], 'type' => $data['type'], 'file_id' => $files->store($request->file('file'), 'document', 'file')->id, 'uploaded_by' => $request->user()->id]);
        $this->toast('Document uploaded.');

        return back();
    }

    public function destroyDocument(Employee $employee, EmployeeDocument $document): RedirectResponse
    {
        abort_unless($document->employee_id === $employee->id, 404);
        $document->delete();
        $this->toast('Document deleted.');

        return back();
    }
}
