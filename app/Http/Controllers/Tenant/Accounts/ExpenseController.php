<?php

namespace App\Http\Controllers\Tenant\Accounts;

use App\Core\Files\FileStorage;
use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Accounts\Expense;
use App\Models\Accounts\ExpenseCategory;
use App\Models\Fees\FeePayment;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Expenses with categories, receipt attachments and optional approval. */
class ExpenseController extends Controller
{
    public const DEFAULT_CATEGORIES = ['Salaries', 'Rent', 'Electricity', 'Gas', 'Water', 'Internet & phone', 'Stationery', 'Repairs & maintenance', 'Transport & fuel', 'Events', 'Cleaning', 'Miscellaneous'];

    public function __construct(private TenantContext $tenant) {}

    /** Expenses page. The app (GET /api/v1/admin/expenses) gets the same data as JSON. */
    public function index(Request $request, InstitutionSettings $settings): Response|JsonResponse
    {
        if (! ExpenseCategory::query()->exists()) {
            foreach (self::DEFAULT_CATEGORIES as $n) {
                ExpenseCategory::query()->create(['name' => $n]);
            }
        }
        $f = ['from' => (string) $request->query('from', LocalDate::today()->startOfMonth()->toDateString()), 'to' => (string) $request->query('to', LocalDate::today()->toDateString()), 'category' => $request->integer('category') ?: null, 'status' => (string) $request->query('status', 'all'), 'search' => trim((string) $request->query('search', ''))];
        $q = Expense::query()->whereBetween('spent_on', [$f['from'], $f['to']])
            ->when($f['category'], fn ($w, $c) => $w->where('category_id', $c))
            ->when(in_array($f['status'], ['pending', 'approved', 'rejected'], true), fn ($w) => $w->where('status', $f['status']))
            ->when($f['search'] !== '', fn ($w) => $w->where(fn ($x) => $x->where('payee', 'like', "%{$f['search']}%")->orWhere('description', 'like', "%{$f['search']}%")->orWhere('reference', $f['search'])))
            ->orderByDesc('spent_on')->orderByDesc('id');
        $u = $request->user();

        return $this->respondPage($request, 'tenant/accounts/expenses', [
            'items' => (clone $q)->with(['category:id,name', 'attachment', 'creator:id,name', 'approver:id,name'])->paginate(30)->withQueryString()->through(fn (Expense $e) => [
                'id' => $e->id, 'spent_on' => $e->spent_on->toDateString(), 'amount' => (float) $e->amount, 'category' => $e->category?->name, 'category_id' => $e->category_id, 'payee' => $e->payee,
                'method' => $e->method, 'reference' => $e->reference, 'description' => $e->description, 'status' => $e->status, 'reject_reason' => $e->reject_reason,
                'attachment' => $e->attachment ? route('files.show', ['uuid' => $e->attachment->uuid]) : null, 'by' => $e->creator?->name, 'approved_by' => $e->approver?->name,
            ]),
            'totals' => ['approved' => (float) (clone $q)->reorder()->where('status', 'approved')->sum('amount'), 'pending' => (float) (clone $q)->reorder()->where('status', 'pending')->sum('amount')],
            'byCategory' => (clone $q)->reorder()->where('status', 'approved')->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')->selectRaw('expense_categories.name, sum(expenses.amount) total')->groupBy('expense_categories.name')->orderByDesc('total')->get()->map(fn ($r) => ['name' => $r->name, 'total' => (float) $r->total]),
            'filters' => $f,
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'methods' => FeePayment::METHODS,
            'approval' => (bool) $settings->get($this->tenant->require(), 'fees.expense_approval', false),
            'can' => ['create' => $u->is_owner || $u->hasPermission('expenses.create'), 'edit' => $u->is_owner || $u->hasPermission('expenses.edit'), 'delete' => $u->is_owner || $u->hasPermission('expenses.delete'), 'approve' => $u->is_owner || $u->hasPermission('expenses.approve')],
        ]);
    }

    /** Saves an expense. The app posts here too (POST /api/v1/admin/expenses, with an optional photo of the bill). */
    public function store(Request $request, InstitutionSettings $settings, FileStorage $files, PlanLimits $limits): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request);
        $u = $request->user();
        $needsApproval = (bool) $settings->get($this->tenant->require(), 'fees.expense_approval', false) && ! ($u->is_owner || $u->hasPermission('expenses.approve'));
        $expense = new Expense([...$data, 'status' => $needsApproval ? 'pending' : 'approved', 'created_by' => $u->id]);
        if ($request->hasFile('attachment')) {
            $limits->assertCanStore($this->tenant->require(), $request->file('attachment')->getSize());
            $expense->attachment_file_id = $files->store($request->file('attachment'), 'document', 'attachment')->id;
        }
        if (! $needsApproval) {
            $expense->forceFill(['approved_by' => $u->id, 'approved_at' => now()]);
        }
        $expense->save();

        return $this->respondDone($request, $needsApproval ? 'Expense saved and sent for approval.' : 'Expense saved.', ['expense' => ['id' => $expense->id, 'status' => $expense->status]], status: 201);
    }

    public function update(Request $request, Expense $expense, FileStorage $files, PlanLimits $limits): RedirectResponse
    {
        if ($expense->status === 'approved' && ! ($request->user()->is_owner || $request->user()->hasPermission('expenses.approve'))) {
            throw ValidationException::withMessages(['expense' => 'Approved expenses can only be changed by someone who approves expenses.']);
        }
        $expense->fill($this->validated($request));
        if ($request->hasFile('attachment')) {
            $limits->assertCanStore($this->tenant->require(), $request->file('attachment')->getSize());
            $expense->attachment_file_id = $files->store($request->file('attachment'), 'document', 'attachment')->id;
        }
        $expense->save();
        $this->toast('Expense updated.');

        return back();
    }

    public function decide(Request $request, Expense $expense): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:255']]);
        if ($expense->status !== 'pending') {
            throw ValidationException::withMessages(['expense' => 'This expense is not waiting for approval.']);
        }
        $expense->forceFill(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'reject_reason' => $data['reason'] ?? null])->save();

        return $this->respondDone($request, $data['decision'] === 'approve' ? 'Expense approved.' : 'Expense rejected.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();
        $this->toast('Expense deleted.');

        return back();
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', TenantRules::unique('expense_categories', 'name')]]);
        ExpenseCategory::query()->create($data);
        $this->toast('Category added.');

        return back();
    }

    /** The expense's own fields. The bill (attachment) is checked here but saved separately as a file. */
    private function validated(Request $request): array
    {
        return Arr::except($request->validate([
            'category_id' => ['required', 'integer', TenantRules::exists('expense_categories')],
            'spent_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payee' => ['nullable', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ], ['spent_on.before_or_equal' => 'The date cannot be in the future.']), ['attachment']);
    }
}
