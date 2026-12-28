<?php

namespace App\Http\Controllers\Tenant\Fees;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Modules\Fees\FeeMessage;
use App\Modules\Fees\PaymentService;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Response;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Fee counter: find a student, see the whole family's open invoices
 * (brothers and sisters together), take one payment, print one receipt.
 */
class CollectionController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    /** Collect fee page. The app (GET /api/v1/admin/fees/collect) gets the same data as JSON. */
    public function index(Request $request): Response|JsonResponse
    {
        $student = $request->integer('student') ? Student::query()->with('guardians')->find($request->integer('student')) : null;
        $family = $student ? collect([$student])->merge($student->siblings()->whereIn('status', ['active', 'inactive']))->unique('id')->values() : collect();
        \Illuminate\Database\Eloquent\Collection::make($family->all())->load(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name']);
        $u = $request->user();

        return $this->respondPage($request, 'tenant/fees/collect', [
            'student' => $student?->only(['id', 'name']),
            'family' => $family->map(fn (Student $s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'class' => $s->currentEnrollment?->label(), 'status' => $s->status,
                'invoices' => FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $s->id)->open()->orderBy('due_date')->get()
                    ->map(fn ($i) => ['id' => $i->id, 'invoice_no' => $i->invoice_no, 'title' => $i->title, 'due_date' => $i->due_date->toDateString(), 'total' => (float) $i->total, 'paid' => (float) $i->paid, 'late_fee' => (float) $i->late_fee, 'balance' => $i->balance(), 'overdue' => $i->due_date->lt(LocalDate::today())]),
            ])->values(),
            'guardian' => $student?->primaryGuardian()?->only(['name', 'relation']),
            'methods' => FeePayment::METHODS,
            'today' => LocalDate::today()->toDateString(),
            'recent' => FeePayment::query()->where('received_by', $u->id)->whereDate('created_at', '>=', now()->subDay())->latest('id')->limit(8)->with('student:id,name')->get()
                ->map(fn ($p) => ['receipt_no' => $p->receipt_no, 'receipt_group' => $p->receipt_group, 'student' => $p->student?->name, 'amount' => (float) $p->amount, 'status' => $p->status, 'at' => $p->created_at?->toIso8601String()]),
            'can' => ['discount' => $u->is_owner || $u->hasPermission('fees.discount'), 'message' => $u->is_owner || $u->hasPermission('fees.message')],
        ]);
    }

    /** Find students by name, admission no., father's name or a parent's mobile. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['students' => []]);
        }
        $phone = PhoneNumber::normalize($q);
        // Someone who left is found while an old fee is still unpaid.
        $students = Student::query()->where(fn ($w) => $w->whereIn('status', ['active', 'inactive'])->orWhereIn('id', FeeInvoice::query()->open()->select('student_id')))
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhereAdmissionNo($q)->orWhere('father_name', 'like', "%{$q}%")
                ->when($phone, fn ($x) => $x->orWhereHas('guardians', fn ($g) => $g->where('phone', $phone)->orWhere('alt_phone', $phone))))
            ->with('currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name')->orderBy('name')->limit(12)->get();
        $balances = FeeInvoice::query()->whereIn('student_id', $students->pluck('id'))->open()->get()->groupBy('student_id')->map(fn ($g) => round($g->sum(fn ($i) => $i->balance()), 2));

        return response()->json(['students' => $students->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'father_name' => $s->father_name, 'class' => in_array($s->status, ['active', 'inactive'], true) ? $s->currentEnrollment?->label() : 'Left the school', 'balance' => $balances[$s->id] ?? 0])]);
    }

    /** Takes a payment. The app posts here too (POST /api/v1/admin/fees/collect): same checks. */
    public function store(Request $request, PaymentService $payments): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:60'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => [Rule::requiredIf(fn () => in_array($request->input('method'), ['bank', 'jazzcash', 'easypaisa', 'cheque', 'online'], true)), 'nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:255'],
            'discount_reason' => ['nullable', 'string', 'max:150'],
        ], ['reference.required' => 'Enter the transaction ID / cheque number.']);
        $created = $payments->collect($data['lines'], $data, $request->user());
        $first = $created->first();
        $message = 'Payment received · Receipt '.$first->receipt_group.' · Rs '.number_format($created->sum('amount')).'.';
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $first->loadMissing('student:id,name');

            return $this->respondDone($request, $message, ['receipt' => [
                'group' => $first->receipt_group, 'amount' => (float) $created->sum('amount'), 'discount' => (float) $created->sum('discount'),
                'student_id' => $first->student_id, 'student' => $first->student?->name, 'paid_on' => $first->paid_on->toDateString(),
                'balance' => $this->balances(collect([$first->student_id]))[$first->student_id] ?? 0.0,
                'pdf_url' => route('api.v1.admin.fees.receipts.pdf', ['group' => $first->receipt_group]),
            ]], status: 201);
        }
        $this->toast($message);

        return redirect()->route('tenant.fees.collect', ['institution' => $this->tenant->require()->slug, 'student' => $created->first()->student_id, 'receipt' => $created->first()->receipt_group]);
    }

    /** Receipts list. The app (GET /api/v1/admin/fees/payments) gets the same data as JSON. */
    public function payments(Request $request): Response|JsonResponse
    {
        $f = ['search' => trim((string) $request->query('search', '')), 'from' => (string) $request->query('from', LocalDate::today()->startOfMonth()->toDateString()), 'to' => (string) $request->query('to', LocalDate::today()->toDateString()), 'method' => $request->query('method') ?: null, 'status' => (string) $request->query('status', 'all')];
        $q = FeePayment::query()->whereBetween('paid_on', [$f['from'], $f['to']])
            ->when($f['method'], fn ($w, $m) => $w->where('method', $m))
            ->when(in_array($f['status'], ['valid', 'reversed'], true), fn ($w) => $w->where('status', $f['status']))
            ->when($f['search'] !== '', fn ($w) => $w->where(fn ($x) => $x->where('receipt_no', $f['search'])->orWhere('receipt_group', $f['search'])->orWhere('reference', $f['search'])
                ->orWhereHas('student', fn ($s) => $s->withoutGlobalScope('branch')->where('name', 'like', "%{$f['search']}%")->orWhere('admission_no', $f['search']))))
            ->orderByDesc('paid_on')->orderByDesc('id');
        $totals = (clone $q)->reorder()->where('status', 'valid')->selectRaw('coalesce(sum(amount),0) a, coalesce(sum(discount),0) d, count(*) n')->first();
        $u = $request->user();

        $api = $request->expectsJson() && ! $request->header('X-Inertia');

        return $this->respondPage($request, 'tenant/fees/payments', [
            'items' => $q->with(['student:id,name,admission_no', 'receiver:id,name'])->paginate(30)->withQueryString()->through(fn (FeePayment $p) => [
                ...($api ? ['pdf_url' => route('api.v1.admin.fees.receipts.pdf', ['group' => $p->receipt_group])] : []),
                'id' => $p->id, 'receipt_no' => $p->receipt_no, 'receipt_group' => $p->receipt_group, 'paid_on' => $p->paid_on->toDateString(), 'amount' => (float) $p->amount, 'discount' => (float) $p->discount,
                'method' => FeePayment::METHODS[$p->method] ?? $p->method, 'reference' => $p->reference, 'status' => $p->status, 'reverse_reason' => $p->reverse_reason,
                'student' => $p->student?->only(['id', 'name', 'admission_no']), 'by' => $p->receiver?->name,
            ]),
            'filters' => $f, 'methods' => FeePayment::METHODS,
            'totals' => ['amount' => (float) $totals->a, 'discount' => (float) $totals->d, 'count' => (int) $totals->n],
            'can' => ['reverse' => $u->is_owner || $u->hasPermission('fees.reverse')],
        ]);
    }

    public function reverse(Request $request, string $group, PaymentService $payments): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        abort_unless(FeePayment::query()->where('receipt_group', $group)->exists(), 404);
        $n = $payments->reverse($group, $data['reason'], $request->user());

        return $this->respondDone($request, "Receipt {$group} reversed".($n > 1 ? " ({$n} children)" : '').'. The invoices are open again.');
    }

    public function message(Student $student, FeeMessage $messages): JsonResponse
    {
        return response()->json($messages->forStudent($student));
    }

    /** Printable receipt (A4, A5 or 80 mm thermal). */
    public function receipt(Request $request, string $group, InstitutionSettings $settings): View
    {
        return view('print.fee-receipt', $this->receiptData($group, $settings, $request->query('size')));
    }

    /** Receipt as a PDF file (to save or send on WhatsApp). */
    public function receiptPdf(Request $request, string $group, InstitutionSettings $settings): HttpResponse
    {
        $data = $this->receiptData($group, $settings, $request->query('size'));
        $html = view('print.fee-receipt', [...$data, 'pdf' => true])->render();
        $thermal = $data['size'] === 'thermal';
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $mpdf = new Mpdf(['tempDir' => $dir, 'format' => $thermal ? [80, 230] : strtoupper($data['size']), 'margin_left' => $thermal ? 3 : 8, 'margin_right' => $thermal ? 3 : 8, 'margin_top' => 6, 'margin_bottom' => 6, 'default_font' => 'dejavusans']);
        $mpdf->SetTitle("Receipt {$group}");
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="receipt-'.preg_replace('/[^A-Za-z0-9-]/', '', $group).'.pdf"']);
    }

    public function receiptData(string $group, InstitutionSettings $settings, ?string $size): array
    {
        $payments = FeePayment::query()->where('receipt_group', $group)->with(['allocations.invoice.items', 'student.currentEnrollment.schoolClass:id,name', 'student.currentEnrollment.section:id,name', 'student.guardians', 'receiver:id,name'])->orderBy('id')->get();
        abort_if($payments->isEmpty(), 404);
        $institution = $this->tenant->require();
        $s = $settings->all($institution)['receipts'];

        return [
            'institution' => $institution, 'phone' => PhoneNumber::display($institution->phone), 'group' => $group, 'payments' => $payments,
            'balances' => $this->balances($payments->pluck('student_id')->unique()), 'methods' => FeePayment::METHODS,
            'footer' => $s['footer'], 'showBalance' => (bool) $s['show_balance'],
            'size' => in_array($size, ['a4', 'a5', 'thermal'], true) ? $size : $s['paper_size'], 'pdf' => false,
        ];
    }

    /** @return array<int, float> */
    private function balances(Collection $studentIds): array
    {
        return FeeInvoice::query()->withoutGlobalScope('branch')->whereIn('student_id', $studentIds)->open()->get()->groupBy('student_id')->map(fn ($g) => round($g->sum(fn ($i) => $i->balance()), 2))->all();
    }
}
