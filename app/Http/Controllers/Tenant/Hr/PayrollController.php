<?php

namespace App\Http\Controllers\Tenant\Hr;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Fees\FeePayment;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\Payslip;
use App\Models\Hr\SalaryPayment;
use App\Modules\Hr\PayrollService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Monthly payroll: generate draft → adjust → finalize → pay; payslips; exports. */
class PayrollController extends Controller
{
    public function __construct(private TenantContext $tenant, private PayrollService $payroll) {}

    public function index(Request $request): Response
    {
        $runs = PayrollRun::query()->withCount('payslips')->withSum('payslips as net_total', 'net')->withSum('payslips as paid_total', 'paid')->orderByDesc('period')->limit(24)->get();

        return Inertia::render('tenant/payroll/index', [
            'runs' => $runs->map(fn ($r) => ['id' => $r->id, 'period' => $r->period, 'status' => $r->status, 'count' => $r->payslips_count, 'net' => (float) $r->net_total, 'paid' => (float) $r->paid_total]),
            'suggested' => LocalDate::today()->format('Y-m'),
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        ['run' => $run, 'skipped' => $skipped] = $this->payroll->generate($data['period'], $request->user());
        $this->toast('Payroll prepared for '.CarbonImmutable::createFromFormat('!Y-m', $run->period)->format('F Y').'.'.($skipped ? ' Skipped (no salary set): '.implode(', ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? '…' : '').'.' : ''));

        return redirect()->route('tenant.payroll.show', ['institution' => $this->tenant->require()->slug, 'run' => $run->id]);
    }

    public function show(Request $request, PayrollRun $run): Response
    {
        $slips = $run->payslips()->with(['employee:id,name,employee_no,designation,salary_method,bank_name,bank_account_no', 'payments' => fn ($q) => $q->latest('id')])->get()->sortBy('employee.name')->values();

        return Inertia::render('tenant/payroll/show', [
            'run' => ['id' => $run->id, 'period' => $run->period, 'status' => $run->status, 'working_days' => $run->working_days, 'rules' => $run->rules, 'finalized_at' => $run->finalized_at?->toIso8601String(), 'finalized_by' => $run->finalizer?->name],
            'slips' => $slips->map(fn (Payslip $p) => [
                'id' => $p->id, 'employee' => $p->employee?->only(['id', 'name', 'employee_no', 'designation', 'salary_method']), 'bank' => $p->employee?->bank_account_no ? trim(($p->employee->bank_name ?? '').' ····'.substr($p->employee->bank_account_no, -4)) : null,
                'basic' => (float) $p->basic, 'prorate' => $p->prorate, 'earnings' => $p->earnings, 'deductions' => $p->deductions, 'attendance' => $p->attendance,
                'gross' => (float) $p->gross, 'absent_deduction' => (float) $p->absent_deduction, 'advance_deduction' => (float) $p->advance_deduction, 'bonus' => (float) $p->bonus, 'bonus_note' => $p->bonus_note,
                'other_deduction' => (float) $p->other_deduction, 'other_deduction_note' => $p->other_deduction_note, 'total_deductions' => (float) $p->total_deductions, 'net' => (float) $p->net, 'paid' => (float) $p->paid, 'balance' => $p->balance(), 'status' => $p->status,
                'outstanding_advance' => $run->status === 'draft' ? $this->payroll->outstandingAdvance($p->employee) : null,
                'payments' => $p->payments->map(fn ($x) => ['id' => $x->id, 'amount' => (float) $x->amount, 'paid_on' => $x->paid_on->toDateString(), 'method' => FeePayment::METHODS[$x->method] ?? $x->method, 'reference' => $x->reference, 'status' => $x->status, 'reverse_reason' => $x->reverse_reason]),
            ]),
            'totals' => ['gross' => round($slips->sum('gross'), 2), 'deductions' => round($slips->sum('total_deductions'), 2), 'net' => round($slips->sum('net'), 2), 'paid' => round($slips->sum('paid'), 2)],
            'methods' => FeePayment::METHODS,
            'today' => LocalDate::today()->toDateString(),
            'can' => $this->can($request),
            'without_salary' => $run->status === 'draft' ? $this->payroll->withoutSalary($run->period) : [],
        ]);
    }

    public function adjust(Request $request, Payslip $payslip): RedirectResponse
    {
        $data = $request->validate([
            'bonus' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'bonus_note' => ['nullable', 'string', 'max:150'],
            'other_deduction' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'other_deduction_note' => ['nullable', 'string', 'max:150'],
            'advance_deduction' => ['nullable', 'numeric', 'min:0'], 'absent_deduction' => ['nullable', 'numeric', 'min:0'],
        ]);
        abort_unless(PayrollRun::query()->whereKey($payslip->run_id)->exists(), 404); // payslip from this branch
        if ((float) ($data['other_deduction'] ?? 0) > 0 && blank($data['other_deduction_note'] ?? null)) {
            return back()->withErrors(['other_deduction_note' => 'Say what the deduction is for.']);
        }
        $this->payroll->adjust($payslip, $data);
        $this->toast("{$payslip->employee->name}’s payslip updated.");

        return back();
    }

    public function finalize(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->finalize($run, $request->user());
        $this->toast('Payroll finalized. Payslips can now be printed and salaries paid.');

        return back();
    }

    public function reopen(PayrollRun $run): RedirectResponse
    {
        $this->payroll->reopen($run);
        $this->toast('Payroll reopened as a draft.');

        return back();
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate([
            'amounts' => ['required', 'array', 'min:1'], 'amounts.*' => ['nullable', 'numeric', 'min:0'],
            'paid_on' => ['required', 'date_format:Y-m-d'], 'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);
        $paid = $this->payroll->pay($run, $data['amounts'], $data, $request->user());
        $this->toast('Salary paid to '.$paid->count().' '.str('person')->plural($paid->count()).' · Rs '.number_format($paid->sum('amount')).'.');

        return back();
    }

    public function reverse(Request $request, SalaryPayment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->payroll->reverse($payment, $data['reason'], $request->user());
        $this->toast('Salary payment reversed.');

        return back();
    }

    /** Payslips to print: one, several (ids[]) or the whole run. */
    public function payslips(Request $request, PayrollRun $run): View|HttpResponse|RedirectResponse
    {
        $q = $run->payslips()->with(['employee', 'payments' => fn ($x) => $x->where('status', 'valid')]);
        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));
        if ($ids) {
            $q->whereIn('id', $ids);
        }
        $slips = $q->get()->sortBy('employee.name')->values();
        if ($slips->isEmpty()) {
            $this->toast('There are no payslips to print yet. Set each staff member’s salary (staff profile → Salary), then press Recalculate.', 'warning');

            return redirect()->route('tenant.payroll.show', ['institution' => $this->tenant->require()->slug, 'run' => $run->id]);
        }
        $data = ['institution' => $this->tenant->require(), 'run' => $run, 'slips' => $slips, 'month' => CarbonImmutable::createFromFormat('!Y-m', $run->period)->format('F Y'), 'phone' => PhoneNumber::display($this->tenant->require()->phone), 'pdf' => $request->boolean('pdf'), 'methods' => FeePayment::METHODS];
        if (! $data['pdf']) {
            return view('print.payslips', $data);
        }
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $mpdf = new Mpdf(['tempDir' => $dir, 'format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10, 'default_font' => 'dejavusans']);
        $mpdf->SetTitle("Payslips {$run->period}");
        $mpdf->WriteHTML(view('print.payslips', $data)->render());
        $name = $slips->count() === 1 ? 'payslip-'.$slips->first()->employee->employee_no.'-'.$run->period : 'payslips-'.$run->period;

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9-]/', '', $name).'.pdf"']);
    }

    /** A staff member's own finalized payslip ("My leave & pay"). */
    public function mine(Request $request, Payslip $payslip): View|HttpResponse
    {
        $me = $request->user()->employee;
        $run = PayrollRun::query()->withoutGlobalScope('branch')->findOrFail($payslip->run_id);
        abort_unless($me && $me->id === $payslip->employee_id && $run->status === 'finalized', 404);
        $request->query->set('ids', [$payslip->id]);

        return $this->payslips($request, $run);
    }

    /** Payroll register or bank transfer sheet. */
    public function export(Request $request, PayrollRun $run): StreamedResponse
    {
        $bank = $request->query('sheet') === 'bank';
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $slips = $run->payslips()->with('employee')->get()->sortBy('employee.name')->values();
        if ($bank) {
            $head = ['Employee no.', 'Name', 'Bank', 'Account title', 'Account no. / IBAN', 'Net salary'];
            $rows = $slips->filter(fn ($p) => $p->employee?->salary_method === 'bank')->map(fn ($p) => [$p->employee->employee_no, $p->employee->name, $p->employee->bank_name ?? '', $p->employee->bank_account_title ?? $p->employee->name, $p->employee->bank_account_no ?? '', (float) $p->net]);
        } else {
            $head = ['Employee no.', 'Name', 'Designation', 'Basic', 'Allowances', 'Bonus', 'Gross', 'Absent days', 'Absent deduction', 'Advance', 'Other deductions', 'Total deductions', 'Net', 'Paid', 'Status'];
            $rows = $slips->map(fn ($p) => [$p->employee->employee_no, $p->employee->name, $p->employee->designation ?? '', round((float) $p->basic * $p->prorate, 2), collect($p->earnings)->sum('amount'), (float) $p->bonus, (float) $p->gross, $p->attendance['deduct_days'] ?? 0, (float) $p->absent_deduction, (float) $p->advance_deduction, collect($p->deductions)->sum('amount') + (float) $p->other_deduction, (float) $p->total_deductions, (float) $p->net, (float) $p->paid, ucfirst($p->status)]);
        }

        return response()->streamDownload(function () use ($head, $rows, $format) {
            $w = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues($head));
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues($r));
            }
            $w->close();
        }, ($bank ? 'bank-transfer-' : 'payroll-').$run->period.'.'.$format);
    }

    private function can(Request $request): array
    {
        $u = $request->user();
        $c = fn ($p) => $u->is_owner || $u->hasPermission($p);

        return ['generate' => $c('payroll.generate'), 'finalize' => $c('payroll.finalize'), 'pay' => $c('payroll.pay')];
    }
}
