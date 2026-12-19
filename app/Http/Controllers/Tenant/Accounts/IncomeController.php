<?php

namespace App\Http\Controllers\Tenant\Accounts;

use App\Core\Files\FileStorage;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Accounts\Income;
use App\Models\Accounts\IncomeCategory;
use App\Models\Fees\FeePayment;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Other income (not student fees): donations, canteen rent, sale of books/uniforms… */
class IncomeController extends Controller
{
    public const DEFAULT_CATEGORIES = ['Donations', 'Canteen / tuck shop', 'Sale of books & uniforms', 'Hall / ground rent', 'Bank profit', 'Miscellaneous'];

    public function __construct(private TenantContext $tenant) {}

    public function index(Request $request): Response
    {
        if (! IncomeCategory::query()->exists()) {
            foreach (self::DEFAULT_CATEGORIES as $n) {
                IncomeCategory::query()->create(['name' => $n]);
            }
        }
        $f = ['from' => (string) $request->query('from', LocalDate::today()->startOfMonth()->toDateString()), 'to' => (string) $request->query('to', LocalDate::today()->toDateString()), 'category' => $request->integer('category') ?: null, 'search' => trim((string) $request->query('search', ''))];
        $q = Income::query()->whereBetween('received_on', [$f['from'], $f['to']])
            ->when($f['category'], fn ($w, $c) => $w->where('category_id', $c))
            ->when($f['search'] !== '', fn ($w) => $w->where(fn ($x) => $x->where('payer', 'like', "%{$f['search']}%")->orWhere('description', 'like', "%{$f['search']}%")->orWhere('reference', $f['search'])))
            ->orderByDesc('received_on')->orderByDesc('id');
        $u = $request->user();

        return Inertia::render('tenant/accounts/income', [
            'items' => (clone $q)->with(['category:id,name', 'attachment', 'creator:id,name'])->paginate(30)->withQueryString()->through(fn (Income $i) => [
                'id' => $i->id, 'received_on' => $i->received_on->toDateString(), 'amount' => (float) $i->amount, 'category' => $i->category?->name, 'category_id' => $i->category_id, 'payer' => $i->payer,
                'method' => $i->method, 'reference' => $i->reference, 'description' => $i->description,
                'attachment' => $i->attachment ? route('files.show', ['uuid' => $i->attachment->uuid]) : null, 'by' => $i->creator?->name,
            ]),
            'total' => (float) (clone $q)->reorder()->sum('amount'),
            'filters' => $f,
            'categories' => IncomeCategory::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'methods' => FeePayment::METHODS,
            'can' => ['create' => $u->is_owner || $u->hasPermission('income.create'), 'edit' => $u->is_owner || $u->hasPermission('income.edit'), 'delete' => $u->is_owner || $u->hasPermission('income.delete')],
        ]);
    }

    public function store(Request $request, FileStorage $files, PlanLimits $limits): RedirectResponse
    {
        $income = new Income([...$this->validated($request), 'created_by' => $request->user()->id]);
        if ($request->hasFile('attachment')) {
            $limits->assertCanStore($this->tenant->require(), $request->file('attachment')->getSize());
            $income->attachment_file_id = $files->store($request->file('attachment'), 'document', 'attachment')->id;
        }
        $income->save();
        $this->toast('Income recorded.');

        return back();
    }

    public function update(Request $request, Income $income, FileStorage $files, PlanLimits $limits): RedirectResponse
    {
        $income->fill($this->validated($request));
        if ($request->hasFile('attachment')) {
            $limits->assertCanStore($this->tenant->require(), $request->file('attachment')->getSize());
            $income->attachment_file_id = $files->store($request->file('attachment'), 'document', 'attachment')->id;
        }
        $income->save();
        $this->toast('Income updated.');

        return back();
    }

    public function destroy(Income $income): RedirectResponse
    {
        $income->delete();
        $this->toast('Income entry deleted.');

        return back();
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', TenantRules::unique('income_categories', 'name')]]);
        IncomeCategory::query()->create($data);
        $this->toast('Category added.');

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'category_id' => ['required', 'integer', TenantRules::exists('income_categories')],
            'received_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'payer' => ['nullable', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ], ['received_on.before_or_equal' => 'The date cannot be in the future.']);
    }
}
