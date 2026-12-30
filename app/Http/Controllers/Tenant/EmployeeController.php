<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Section;
use App\Models\Academics\TimetableEntry;
use App\Models\Employee;
use App\Modules\Hr\SalaryService;
use App\Rules\PakistaniMobile;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Staff directory (create / edit / delete). The full HR profile is in Hr\StaffProfileController. */
class EmployeeController extends Controller
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'active');
        $role = (string) $request->query('role', 'all');
        $u = $request->user();

        $items = Employee::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($role === 'teachers', fn ($q) => $q->where('is_teacher', true))
            ->when($role === 'staff', fn ($q) => $q->where('is_teacher', false))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('employee_no', 'like', "%{$search}%")->orWhere('phone', 'like', '%'.(PhoneNumber::normalize($search) ?? $search).'%')->orWhere('designation', 'like', "%{$search}%")))
            ->with('user:id,name,email,username,phone,status')
            ->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (Employee $e) => [
                ...$e->only(['id', 'employee_no', 'name', 'father_name', 'cnic', 'email', 'designation', 'employment_type', 'qualification', 'address', 'is_teacher', 'status']),
                'phone' => PhoneNumber::display($e->phone),
                'joining_date' => $e->joining_date?->toDateString(),
                'leaving_date' => $e->leaving_date?->toDateString(),
                'user' => $e->user ? ['id' => $e->user->id, 'login' => $e->user->usernameAt($this->tenant->require()->slug) ?? $e->user->email ?? PhoneNumber::display($e->user->phone), 'status' => $e->user->status] : null,
            ]);

        return Inertia::render('tenant/employees', [
            'items' => $items,
            'filters' => ['search' => $search, 'status' => $status, 'role' => $role],
            'types' => Employee::TYPES,
            'statuses' => Employee::STATUSES,
            'counts' => ['active' => Employee::query()->where('status', 'active')->count(), 'teachers' => Employee::query()->active()->teachers()->count()],
            'can' => ['create' => $u->hasPermission('employees.create'), 'edit' => $u->hasPermission('employees.edit'), 'delete' => $u->hasPermission('employees.delete'), 'users' => $u->hasPermission('users.create'),
                'salary' => $u->hasPermission('employees.salary.edit') && $this->tenant->require()->hasModule('payroll')],
        ]);
    }

    public function store(Request $request, SequenceGenerator $numbers): RedirectResponse
    {
        abort_if($this->branch->id() === null, 422);
        $data = $this->validated($request);
        $salary = $request->validate(['monthly_salary' => ['nullable', 'numeric', 'min:0', 'max:99999999']])['monthly_salary'] ?? null;
        $data['employee_no'] = ($data['employee_no'] ?? null) ?: $numbers->next('employee', $this->tenant->id(), 'EMP-', 4);
        $employee = Employee::query()->create($data);
        // Optional joining salary, recorded in salary history like any later change.
        if ($salary !== null && (float) $salary > 0 && $request->user()->hasPermission('employees.salary.edit') && $this->tenant->require()->hasModule('payroll')) {
            app(SalaryService::class)->update($employee, (float) $salary, [], $data['joining_date'] ?? now()->toDateString(), 'Joining salary', $request->user());
        }
        $this->toast("{$data['name']} added to staff.");

        return redirect()->route('tenant.staff.show', ['institution' => $this->tenant->require()->slug, 'employee' => $employee->id]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        $data['employee_no'] = ($data['employee_no'] ?? null) ?: $employee->employee_no;
        $employee->update($data);
        $this->toast('Staff record saved.');

        return back();
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $inUse = ClassSubject::query()->where('teacher_id', $employee->id)->exists()
            || TimetableEntry::query()->where('teacher_id', $employee->id)->exists()
            || Section::query()->where('class_teacher_id', $employee->id)->exists();
        if ($inUse) {
            return back()->withErrors(['employee' => 'This person is assigned to classes or the timetable. Mark them as resigned instead, or remove the assignments first.']);
        }
        $employee->delete();
        $this->toast('Staff record deleted.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Employee $employee = null): array
    {
        $tenantId = $this->tenant->require()->id;
        $request->merge(['cnic' => $request->filled('cnic') ? preg_replace('/\D/', '', (string) $request->input('cnic')) : null]);

        $data = $request->validate([
            'employee_no' => ['nullable', 'string', 'max:30', Rule::unique('employees', 'employee_no')->where('institution_id', $tenantId)->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:120'],
            'father_name' => ['nullable', 'string', 'max:120'],
            'cnic' => ['nullable', 'digits:13', Rule::unique('employees', 'cnic')->where('institution_id', $tenantId)->ignore($employee?->id)],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'email' => ['nullable', 'email', 'max:150'],
            'designation' => ['nullable', 'string', 'max:80'],
            'employment_type' => ['required', Rule::in(array_keys(Employee::TYPES))],
            'joining_date' => ['nullable', 'date', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'qualification' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'gender' => ['nullable', Rule::in(array_keys(Employee::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:'.LocalDate::today()->subYears(14)->toDateString()],
            'alt_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'department' => ['nullable', 'string', 'max:80'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'salary_method' => ['nullable', Rule::in(['cash', 'bank'])],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_title' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 -]+$/'],
            'is_teacher' => ['boolean'],
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'leaving_date' => ['nullable', 'required_unless:status,active', 'date', 'after_or_equal:joining_date'],
        ], ['cnic.digits' => 'CNIC must have 13 digits (e.g. 35202-1234567-1).', 'leaving_date.required_unless' => 'Give the leaving date.']);

        $data['phone'] = PhoneNumber::normalize($data['phone'] ?? null);
        foreach (['alt_phone', 'emergency_contact_phone'] as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = PhoneNumber::normalize($data[$k]);
            }
        }
        if (array_key_exists('bank_account_no', $data) && $data['bank_account_no']) {
            $data['bank_account_no'] = strtoupper(preg_replace('/\s+/', '', $data['bank_account_no']));
        }
        $data['salary_method'] ??= $employee->salary_method ?? 'cash';
        if ($data['status'] === 'active') {
            $data['leaving_date'] = null;
        }

        return $data;
    }
}
