<?php

namespace App\Http\Controllers\Tenant\Fees;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateFeeInvoices;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Fees\FeeGenerationRun;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Modules\Fees\InvoiceService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Response;

/** Fee invoices (vouchers): list, generate, cancel, installments, printable vouchers. */
class InvoiceController extends Controller
{
    /** Above this many students, generation runs on the queue with a progress bar. */
    public const SYNC_LIMIT = 150;

    public function __construct(private TenantContext $tenant, private InvoiceService $invoices) {}

    public function index(Request $request): Response|JsonResponse
    {
        $f = [
            'search' => trim((string) $request->query('search', '')), 'status' => (string) $request->query('status', 'open'),
            'period' => preg_match('/^\d{4}-\d{2}$/', (string) $request->query('period')) ? $request->query('period') : null,
            'class' => $request->integer('class') ?: null, 'section' => $request->integer('section') ?: null,
        ];
        $q = $this->filtered($f);
        $sums = (clone $q)->reorder()->where('status', '!=', 'cancelled')->selectRaw('count(*) n, coalesce(sum(total),0) total, coalesce(sum(paid),0) paid')->first();

        return $this->respondPage($request, 'tenant/fees/invoices', [
            'items' => $q->with(['student:id,name,admission_no,father_name', 'schoolClass:id,name', 'section:id,name'])->paginate(30)->withQueryString()
                ->through(fn (FeeInvoice $i) => $this->row($i)),
            'filters' => $f,
            'summary' => ['count' => (int) $sums->n, 'total' => (float) $sums->total, 'paid' => (float) $sums->paid, 'balance' => round((float) $sums->total - (float) $sums->paid, 2)],
            'classes' => $this->classOptions(),
            'periods' => FeeInvoice::query()->whereNotNull('period')->distinct()->orderByDesc('period')->limit(24)->pluck('period'),
            'can' => ['generate' => $this->allowed('fees.generate'), 'collect' => $this->allowed('fees.collect'), 'cancel' => $this->allowed('fees.cancel_invoice')],
        ]);
    }

    public function show(Request $request, FeeInvoice $invoice): Response|JsonResponse
    {
        $invoice->load(['items', 'student.guardians', 'schoolClass:id,name', 'section:id,name']);
        $payments = FeePayment::query()->whereHas('allocations', fn ($a) => $a->where('invoice_id', $invoice->id))
            ->with(['allocations' => fn ($a) => $a->where('invoice_id', $invoice->id), 'receiver:id,name'])->orderBy('id')->get();

        return $this->respondPage($request, 'tenant/fees/invoice', [
            'invoice' => [
                ...$this->row($invoice), 'issue_date' => $invoice->issue_date->toDateString(), 'subtotal' => (float) $invoice->subtotal, 'discount' => (float) $invoice->discount, 'late_fee' => (float) $invoice->late_fee,
                'kind' => $invoice->kind, 'cancel_reason' => $invoice->cancel_reason, 'cancelled_at' => $invoice->cancelled_at?->toIso8601String(),
                'items' => $invoice->items->map(fn ($i) => ['description' => $i->description, 'amount' => (float) $i->amount, 'discount' => (float) $i->discount, 'discount_reason' => $i->discount_reason, 'net' => (float) $i->net]),
                'parent' => $invoice->parent_id ? FeeInvoice::query()->whereKey($invoice->parent_id)->first(['id', 'invoice_no'])?->only(['id', 'invoice_no']) : null,
                'children' => FeeInvoice::query()->where('parent_id', $invoice->id)->get()->map(fn ($c) => $this->row($c)),
            ],
            'payments' => $payments->map(fn ($p) => ['receipt_no' => $p->receipt_no, 'receipt_group' => $p->receipt_group, 'paid_on' => $p->paid_on->toDateString(), 'amount' => (float) $p->allocations->sum('amount'), 'discount' => (float) $p->allocations->sum('discount'), 'method' => FeePayment::METHODS[$p->method] ?? $p->method, 'status' => $p->status, 'by' => $p->receiver?->name]),
            'can' => ['collect' => $this->allowed('fees.collect'), 'cancel' => $this->allowed('fees.cancel_invoice')],
        ]);
    }

    public function create(Request $request, InstitutionSettings $settings): Response|JsonResponse
    {
        FeeHead::ensureDefaults();
        $session = AcademicSession::current();
        $dueDay = (int) $settings->get($this->tenant->require(), 'fees.due_day', 10);
        $month = LocalDate::today()->startOfMonth();
        $student = $request->integer('student') ? Student::query()->with('currentEnrollment')->find($request->integer('student')) : null;
        $run = $request->integer('run') ? FeeGenerationRun::query()->find($request->integer('run')) : null;

        return $this->respondPage($request, 'tenant/fees/generate', [
            'session' => $session?->only(['id', 'name']),
            'classes' => $this->classOptions(),
            'heads' => FeeHead::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'frequency']),
            'defaults' => ['period' => $month->format('Y-m'), 'issue_date' => LocalDate::today()->toDateString(), 'due_date' => $month->day(min($dueDay, 28))->max(LocalDate::today())->toDateString()],
            'student' => $student ? ['id' => $student->id, 'name' => $student->name, 'admission_no' => $student->admission_no, 'class' => $student->currentEnrollment?->label(), 'monthly' => $this->invoices->previewMonthly($student)] : null,
            'run' => $run ? $this->runPayload($run) : null,
            'recentRuns' => FeeGenerationRun::query()->latest('id')->limit(8)->get()->map(fn ($r) => $this->runPayload($r)),
            'periodsDone' => FeeInvoice::query()->where('kind', 'monthly')->where('status', '!=', 'cancelled')->selectRaw('period, count(*) c')->groupBy('period')->orderByDesc('period')->limit(6)->pluck('c', 'period'),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $session = AcademicSession::current() ?? abort(422, 'No current session.');
        $data = $request->validate([
            'kind' => ['required', Rule::in(['monthly', 'one_off'])],
            'period' => ['required_if:kind,monthly', 'nullable', 'date_format:Y-m'],
            'title' => ['nullable', 'string', 'max:120'],
            'scope' => ['required', Rule::in(['all', 'class', 'section', 'students'])],
            'class_id' => ['required_if:scope,class', 'nullable', 'integer', TenantRules::exists('classes')],
            'section_id' => ['required_if:scope,section', 'nullable', 'integer', TenantRules::exists('sections')],
            'student_ids' => ['required_if:scope,students', 'array', 'max:500'],
            'student_ids.*' => ['integer'],
            'heads' => ['required_if:kind,one_off', 'array', 'max:10'],
            'heads.*.fee_head_id' => ['required', 'integer', TenantRules::exists('fee_heads')],
            'heads.*.source' => ['required', Rule::in(['profile', 'fixed'])],
            'heads.*.amount' => ['required_if:heads.*.source,fixed', 'nullable', 'numeric', 'min:1', 'max:9999999'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
        ], ['due_date.after_or_equal' => 'The due date must be on or after the issue date.']);

        $data['title'] = ($data['title'] ?? null) ?: ($data['kind'] === 'monthly'
            ? 'Monthly fee · '.CarbonImmutable::createFromFormat('!Y-m', $data['period'])->format('F Y')
            : FeeHead::query()->whereIn('id', collect($data['heads'])->pluck('fee_head_id'))->pluck('name')->implode(' + '));
        $data['heads'] = array_values($data['heads'] ?? []);

        $forApp = $request->expectsJson() && ! $request->header('X-Inertia');
        $run = $this->invoices->createRun($data, $session, $request->user());
        if ($run->total <= self::SYNC_LIMIT) {
            $this->invoices->processRun($run);
            $run->refresh();
            $message = $run->status === 'done'
                ? "{$run->created} ".str('invoice')->plural($run->created).' created'.($run->skipped ? ", {$run->skipped} skipped (already generated or nothing to charge)" : '').'.'
                : "Generation stopped with an error after {$run->processed} students. Run it again — invoices already created are skipped.";
            if (! $forApp) {
                $this->toast($message, $run->status === 'done' ? 'success' : 'error');
            }
        } else {
            GenerateFeeInvoices::dispatch($this->tenant->id(), $run->id);
            $message = "Making invoices for {$run->total} students. This takes a minute or two.";
        }
        if ($forApp) {
            return response()->json(['message' => $message, 'run' => $this->runPayload($run)]);
        }

        return redirect()->route('tenant.fees.generate', ['institution' => $this->tenant->require()->slug, 'run' => $run->id]);
    }

    public function run(FeeGenerationRun $run): JsonResponse
    {
        return response()->json($this->runPayload($run));
    }

    public function cancel(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->invoices->cancel($invoice, $data['reason'], $request->user());
        $this->toast("Invoice {$invoice->invoice_no} cancelled.");

        return back();
    }

    public function split(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'installments' => ['required', 'array', 'min:2', 'max:12'],
            'installments.*.due_date' => ['required', 'date', 'distinct'],
            'installments.*.amount' => ['required', 'numeric', 'min:1'],
        ]);
        $children = $this->invoices->split($invoice, $data['installments'], $request->user());
        $this->toast("Split into {$children->count()} installments.");

        return redirect()->route('tenant.fees.invoices.show', ['institution' => $this->tenant->require()->slug, 'invoice' => $children->first()->id]);
    }

    /** Printable fee vouchers: one invoice, or many (class/period). Three copies per page. */
    public function vouchers(Request $request, InstitutionSettings $settings): View
    {
        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));
        $q = FeeInvoice::query()->where('status', '!=', 'cancelled')->with(['items', 'student.guardians', 'schoolClass:id,name', 'section:id,name']);
        if ($ids) {
            $q->whereIn('id', $ids);
        } else {
            $f = ['status' => (string) $request->query('status', 'open'), 'period' => $request->query('period'), 'class' => $request->integer('class') ?: null, 'section' => $request->integer('section') ?: null, 'search' => ''];
            abort_unless($f['period'] || $f['class'] || $f['section'], 404);
            $q = $this->filtered($f)->with(['items', 'student.guardians', 'schoolClass:id,name', 'section:id,name']);
        }
        $list = $q->limit(400)->get();
        $institution = $this->tenant->require();

        return view('print.fee-vouchers', [
            'institution' => $institution,
            'invoices' => $list,
            'arrears' => $this->arrearsFor($list),
            'phone' => PhoneNumber::display($institution->phone),
            'note' => (string) $settings->get($institution, 'receipts.footer', ''),
            'copies' => $request->query('copies') === '1' ? ['Parent copy'] : ['Parent copy', 'School copy', 'Bank copy'],
        ]);
    }

    // ------------------------------------------------------------------

    public function filtered(array $f)
    {
        $session = AcademicSession::current();

        return FeeInvoice::query()
            ->when($f['status'] === 'open', fn ($q) => $q->open())
            ->when($f['status'] === 'overdue', fn ($q) => $q->open()->whereDate('due_date', '<', LocalDate::today()->toDateString()))
            ->when(in_array($f['status'], ['unpaid', 'partial', 'paid', 'cancelled'], true), fn ($q) => $q->where('status', $f['status']))
            ->when($f['period'] ?? null, fn ($q, $p) => $q->where('period', $p))
            ->when($f['class'] ?? null, fn ($q, $c) => $q->where('class_id', $c))
            ->when($f['section'] ?? null, fn ($q, $s) => $q->where('section_id', $s))
            ->when(($f['search'] ?? '') !== '', function ($q) use ($f) {
                $s = $f['search'];
                $phone = PhoneNumber::normalize($s);
                $q->where(fn ($w) => $w->where('invoice_no', $s)->orWhereHas('student', fn ($st) => $st->withoutGlobalScope('branch')->where(fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('admission_no', $s)->orWhere('father_name', 'like', "%{$s}%")
                    ->when($phone, fn ($y) => $y->orWhereHas('guardians', fn ($g) => $g->where('phone', $phone))))));
            })
            ->orderByDesc('due_date')->orderBy('class_id')->orderBy('id');
    }

    private function row(FeeInvoice $i): array
    {
        return [
            'id' => $i->id, 'invoice_no' => $i->invoice_no, 'title' => $i->title, 'period' => $i->period, 'due_date' => $i->due_date->toDateString(),
            'total' => (float) $i->total, 'paid' => (float) $i->paid, 'balance' => $i->balance(), 'status' => $i->status,
            'overdue' => in_array($i->status, ['unpaid', 'partial'], true) && $i->due_date->lt(LocalDate::today()),
            'student' => $i->student ? ['id' => $i->student->id, 'name' => $i->student->name, 'admission_no' => $i->student->admission_no, 'father_name' => $i->student->father_name] : null,
            'class' => trim(($i->schoolClass?->name ?? '').' '.($i->section?->name ?? '')),
        ];
    }

    private function runPayload(FeeGenerationRun $r): array
    {
        return ['id' => $r->id, 'title' => $r->title, 'status' => $r->status, 'total' => $r->total, 'processed' => $r->processed, 'created' => $r->created, 'skipped' => $r->skipped, 'error' => $r->error, 'at' => $r->created_at?->toIso8601String()];
    }

    /** Older unpaid balance per student (shown on vouchers as arrears). */
    private function arrearsFor($invoices): array
    {
        $out = [];
        foreach ($invoices->groupBy('student_id') as $studentId => $list) {
            $minDue = $list->min('due_date');
            $out[$studentId] = round(FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $studentId)->open()->whereNotIn('id', $list->pluck('id'))->whereDate('due_date', '<', $minDue)->get()->sum(fn ($i) => $i->balance()), 2);
        }

        return $out;
    }

    private function classOptions(): array
    {
        return SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])->values()])->all();
    }

    private function allowed(string $permission): bool
    {
        $u = request()->user();

        return $u->is_owner || $u->hasPermission($permission);
    }
}
