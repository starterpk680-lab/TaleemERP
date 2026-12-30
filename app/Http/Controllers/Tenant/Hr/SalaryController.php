<?php

namespace App\Http\Controllers\Tenant\Hr;

use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Fees\FeePayment;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryComponent;
use App\Modules\Hr\SalaryService;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Salary structure per employee, salary components, and advances. */
class SalaryController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function update(Request $request, Employee $employee, SalaryService $salary): RedirectResponse
    {
        $data = $request->validate([
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'components' => ['array'],
            'components.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'effective_from' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], ['reason.required' => 'Give a reason, e.g. “Annual increment” or “Joining salary”.']);
        foreach (SalaryComponent::query()->where('calc', 'percent')->pluck('id') as $id) {
            if ((float) ($data['components'][$id] ?? 0) > 100) {
                throw ValidationException::withMessages(["components.{$id}" => 'A percentage cannot be more than 100.']);
            }
        }
        $n = $salary->update($employee, (float) $data['basic_salary'], $data['components'] ?? [], $data['effective_from'], $data['reason'], $request->user());
        $this->toast($n ? 'Salary updated. The change is recorded in salary history.' : 'Nothing changed.', $n ? 'success' : 'info');

        return back();
    }

    public function components(): Response
    {
        SalaryComponent::ensureDefaults();

        return Inertia::render('tenant/payroll/components', [
            'components' => SalaryComponent::query()->orderBy('sort_order')->get()->map(fn ($c) => [...$c->only(['id', 'name', 'type', 'calc', 'is_active']), 'default_value' => (float) $c->default_value, 'employees' => DB::table('employee_salary_components')->where('component_id', $c->id)->count()]),
        ]);
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        SalaryComponent::query()->create([...$this->component($request), 'sort_order' => (int) SalaryComponent::query()->max('sort_order') + 1]);
        $this->toast('Component added.');

        return back();
    }

    public function updateComponent(Request $request, SalaryComponent $component): RedirectResponse
    {
        $data = $this->component($request);
        if ($component->calc !== $data['calc'] && DB::table('employee_salary_components')->where('component_id', $component->id)->exists()) {
            throw ValidationException::withMessages(['calc' => 'Staff already have this component. Its type (fixed or %) cannot change; add a new component instead.']);
        }
        $component->update($data);
        $this->toast('Component saved.');

        return back();
    }

    public function destroyComponent(SalaryComponent $component): RedirectResponse
    {
        if (DB::table('employee_salary_components')->where('component_id', $component->id)->exists()) {
            throw ValidationException::withMessages(['component' => 'Staff have this component. Turn it off instead of deleting it.']);
        }
        $component->delete();
        $this->toast('Component deleted.');

        return back();
    }

    // ---- Advances

    public function advances(Request $request): Response
    {
        $status = (string) $request->query('status', 'active');
        $rows = SalaryAdvance::query()->when($status !== 'all', fn ($q) => $q->where('status', $status))->with('employee:id,name,employee_no')->latest('given_on')->limit(300)->get();

        return Inertia::render('tenant/payroll/advances', [
            'items' => $rows->map(fn ($a) => ['id' => $a->id, 'employee' => $a->employee?->only(['id', 'name', 'employee_no']), 'amount' => (float) $a->amount, 'given_on' => $a->given_on->toDateString(), 'method' => $a->method, 'reference' => $a->reference, 'reason' => $a->reason, 'installment' => (float) $a->installment, 'start_period' => $a->start_period, 'status' => $a->status, 'remaining' => $a->remaining(), 'recovered' => $a->recovered()]),
            'filters' => ['status' => $status],
            'employees' => Employee::query()->where('status', 'active')->where('basic_salary', '>', 0)->orderBy('name')->get(['id', 'name', 'employee_no', 'basic_salary'])->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'employee_no' => $e->employee_no, 'basic' => (float) $e->basic_salary]),
            'methods' => FeePayment::METHODS,
            'today' => LocalDate::today()->toDateString(),
            'outstanding' => round($rows->where('status', 'active')->sum(fn ($a) => $a->remaining()), 2),
        ]);
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', TenantRules::exists('employees')],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999'],
            'given_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:255'],
            'installment' => ['required', 'numeric', 'min:1', 'lte:amount'],
            'start_period' => ['required', 'date_format:Y-m'],
        ], ['installment.lte' => 'The monthly installment cannot be more than the advance.']);
        abort_unless(Employee::query()->whereKey($data['employee_id'])->exists(), 404); // same branch
        SalaryAdvance::query()->create([...$data, 'status' => 'active', 'created_by' => $request->user()->id]);
        $this->toast('Advance recorded. It is recovered from salary in installments.');

        return back();
    }

    public function cancelAdvance(SalaryAdvance $advance): RedirectResponse
    {
        if ($advance->recoveries()->exists()) {
            throw ValidationException::withMessages(['advance' => 'Part of this advance has already been recovered through payroll, so it cannot be cancelled.']);
        }
        $advance->update(['status' => 'cancelled']);
        $this->toast('Advance cancelled (entered by mistake). It no longer appears in the cashbook.');

        return back();
    }

    private function component(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['earning', 'deduction'])],
            'calc' => ['required', Rule::in(['fixed', 'percent'])],
            'default_value' => ['nullable', 'numeric', 'min:0', $request->input('calc') === 'percent' ? 'max:100' : 'max:9999999'],
            'is_active' => ['boolean'],
        ]);
        $d['default_value'] = $d['default_value'] ?? 0;

        return $d;
    }
}
