<?php

namespace App\Http\Controllers\Tenant\Accounts;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Accounts\Expense;
use App\Models\Accounts\Income;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Hr\SalaryPayment;
use App\Modules\Fees\CashbookService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Cashbook and finance reports: collection, pending, defaulters, expense, income, summary. */
class FinanceReportController extends Controller
{
    public const TABS = ['collection', 'pending', 'defaulters', 'expenses', 'income', 'summary'];

    public function cashbook(Request $request, CashbookService $cashbook): Response|StreamedResponse
    {
        [$from, $to] = $this->range($request, LocalDate::today()->startOfMonth()->toDateString());
        $method = array_key_exists((string) $request->query('method'), FeePayment::METHODS) ? $request->query('method') : null;
        $data = $cashbook->between($from, $to, $method);
        if (in_array($request->query('export'), ['xlsx', 'csv'], true)) {
            return $this->download("cashbook-{$from}-to-{$to}", $request->query('export'), ['Date', 'Type', 'Reference', 'Description', 'Method', 'In', 'Out', 'Balance'],
                collect([[$from, 'Opening balance', '', '', '', '', '', $data['opening']]])->merge(collect($data['rows'])->map(fn ($r) => [$r['date'], ucfirst($r['type']), $r['ref'], $r['description'], FeePayment::METHODS[$r['method']] ?? $r['method'], $r['in'] ?: '', $r['out'] ?: '', $r['balance']])));
        }

        return Inertia::render('tenant/accounts/cashbook', ['data' => $data, 'filters' => ['from' => $from, 'to' => $to, 'method' => $method], 'methods' => FeePayment::METHODS]);
    }

    public function reports(Request $request): Response|StreamedResponse
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'collection';
        $u = $request->user();
        $needs = in_array($tab, ['expenses', 'income', 'summary'], true) ? 'accounts.reports' : 'fees.reports';
        abort_unless($u->is_owner || $u->hasPermission($needs), 403);
        [$from, $to] = $this->range($request, LocalDate::today()->startOfMonth()->toDateString());
        $group = in_array($request->query('group'), ['day', 'month', 'year'], true) ? $request->query('group') : 'day';
        $f = ['from' => $from, 'to' => $to, 'group' => $group, 'class' => $request->integer('class') ?: null, 'days' => max(0, $request->integer('days', 30)), 'min' => max(0, (float) $request->query('min', 1))];

        $data = match ($tab) {
            'collection' => $this->collection($from, $to, $group),
            'pending' => $this->pending($f),
            'defaulters' => $this->defaulters($f),
            'expenses' => $this->expenses($from, $to),
            'income' => $this->income($from, $to),
            'summary' => $this->summary($from, $to),
        };

        if (in_array($request->query('export'), ['xlsx', 'csv'], true)) {
            [$head, $rows] = $this->exportRows($tab, $data);

            return $this->download("{$tab}-{$from}-to-{$to}", $request->query('export'), $head, $rows);
        }

        return Inertia::render('tenant/accounts/reports', [
            'tab' => $tab, 'filters' => $f, 'data' => $data,
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']),
            'can' => ['fees' => $u->is_owner || $u->hasPermission('fees.reports'), 'accounts' => $u->is_owner || $u->hasPermission('accounts.reports')],
        ]);
    }

    // ------------------------------------------------------------------

    private function range(Request $request, string $defaultFrom): array
    {
        $parse = function ($v, $d) {
            try {
                return $v ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $v)->toDateString() : $d;
            } catch (Throwable) {
                return $d;
            }
        };
        $from = $parse($request->query('from'), $defaultFrom);
        $to = $parse($request->query('to'), LocalDate::today()->toDateString());

        return $from > $to ? [$to, $from] : [$from, $to];
    }

    private function collection(string $from, string $to, string $group): array
    {
        $fmt = ['day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y'][$group];
        $rows = FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$from, $to])
            ->selectRaw("DATE_FORMAT(paid_on, '{$fmt}') k, count(*) n, sum(amount) amount, sum(discount) discount")->groupBy('k')->orderBy('k')->get()
            ->map(fn ($r) => ['key' => $r->k, 'count' => (int) $r->n, 'amount' => (float) $r->amount, 'discount' => (float) $r->discount]);
        $methods = FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$from, $to])->selectRaw('method, sum(amount) a')->groupBy('method')->pluck('a', 'method')
            ->map(fn ($v, $k) => ['method' => FeePayment::METHODS[$k] ?? $k, 'amount' => (float) $v])->values();
        $byClass = FeePayment::query()->where('fee_payments.status', 'valid')->whereBetween('paid_on', [$from, $to])
            ->join('fee_payment_allocations as a', 'a.payment_id', '=', 'fee_payments.id')->join('fee_invoices as i', 'i.id', '=', 'a.invoice_id')
            ->leftJoin('classes as c', 'c.id', '=', 'i.class_id')->selectRaw("coalesce(c.name, '—') name, sum(a.amount) a")->groupBy('c.name', 'c.numeric_level')->orderBy('c.numeric_level')->get()
            ->map(fn ($r) => ['name' => $r->name, 'amount' => (float) $r->a]);

        return ['rows' => $rows, 'total' => round($rows->sum('amount'), 2), 'discount' => round($rows->sum('discount'), 2), 'count' => $rows->sum('count'), 'methods' => $methods, 'byClass' => $byClass,
            'reversed' => (float) FeePayment::query()->where('status', 'reversed')->whereBetween('paid_on', [$from, $to])->sum('amount')];
    }

    private function pending(array $f): array
    {
        $rows = FeeInvoice::query()->open()->when($f['class'], fn ($q, $c) => $q->where('class_id', $c))
            ->with(['student:id,name,admission_no,father_name', 'schoolClass:id,name,numeric_level', 'section:id,name'])->orderBy('due_date')->limit(3000)->get();
        $today = LocalDate::today();

        return [
            'rows' => $rows->map(fn ($i) => ['id' => $i->id, 'invoice_no' => $i->invoice_no, 'student' => $i->student?->only(['id', 'name', 'admission_no', 'father_name']), 'class' => trim(($i->schoolClass?->name ?? '').' '.($i->section?->name ?? '')), 'title' => $i->title, 'due_date' => $i->due_date->toDateString(), 'balance' => $i->balance(), 'overdue' => $i->due_date->lt($today)])->values(),
            'total' => round($rows->sum(fn ($i) => $i->balance()), 2),
            'overdue' => round($rows->filter(fn ($i) => $i->due_date->lt($today))->sum(fn ($i) => $i->balance()), 2),
            'byClass' => $rows->groupBy(fn ($i) => $i->schoolClass?->name ?? '—')->map(fn ($g, $k) => ['name' => $k, 'amount' => round($g->sum(fn ($i) => $i->balance()), 2), 'students' => $g->pluck('student_id')->unique()->count(), 'level' => $g->first()->schoolClass?->numeric_level])->sortBy('level')->values(),
        ];
    }

    /** Students with money overdue for at least N days. */
    private function defaulters(array $f): array
    {
        $cut = LocalDate::today()->subDays($f['days'])->toDateString();
        $rows = FeeInvoice::query()->open()->whereDate('due_date', '<', $cut)->when($f['class'], fn ($q, $c) => $q->where('class_id', $c))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')->with('guardians'), 'schoolClass:id,name', 'section:id,name'])->get()
            ->groupBy('student_id')->map(function ($g) {
                $s = $g->first()->student;

                return ['student' => $s?->only(['id', 'name', 'admission_no', 'father_name']), 'class' => trim(($g->first()->schoolClass?->name ?? '').' '.($g->first()->section?->name ?? '')),
                    'invoices' => $g->count(), 'oldest' => $g->min('due_date')->toDateString(), 'balance' => round($g->sum(fn ($i) => $i->balance()), 2), 'phone' => PhoneNumber::display($s?->primaryGuardian()?->phone)];
            })->filter(fn ($r) => $r['balance'] >= $f['min'])->sortByDesc('balance')->values();

        return ['rows' => $rows, 'total' => round($rows->sum('balance'), 2)];
    }

    private function expenses(string $from, string $to): array
    {
        $q = Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$from, $to]);

        return [
            'byCategory' => (clone $q)->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')->selectRaw('expense_categories.name, count(*) n, sum(expenses.amount) total')->groupBy('expense_categories.name')->orderByDesc('total')->get()->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->n, 'amount' => (float) $r->total]),
            'byMonth' => (clone $q)->selectRaw("DATE_FORMAT(spent_on, '%Y-%m') k, sum(amount) total")->groupBy('k')->orderBy('k')->get()->map(fn ($r) => ['key' => $r->k, 'amount' => (float) $r->total]),
            'total' => (float) (clone $q)->sum('amount'),
            'pending' => (float) Expense::query()->where('status', 'pending')->whereBetween('spent_on', [$from, $to])->sum('amount'),
        ];
    }

    private function income(string $from, string $to): array
    {
        $q = Income::query()->whereBetween('received_on', [$from, $to]);

        return [
            'byCategory' => (clone $q)->join('income_categories', 'income_categories.id', '=', 'incomes.category_id')->selectRaw('income_categories.name, count(*) n, sum(incomes.amount) total')->groupBy('income_categories.name')->orderByDesc('total')->get()->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->n, 'amount' => (float) $r->total]),
            'fees' => (float) FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$from, $to])->sum('amount'),
            'total' => (float) (clone $q)->sum('amount'),
        ];
    }

    /** Month by month: fees + other income − expenses − salaries paid. */
    private function summary(string $from, string $to): array
    {
        $fees = FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$from, $to])->selectRaw("DATE_FORMAT(paid_on, '%Y-%m') k, sum(amount) a")->groupBy('k')->pluck('a', 'k');
        $other = Income::query()->whereBetween('received_on', [$from, $to])->selectRaw("DATE_FORMAT(received_on, '%Y-%m') k, sum(amount) a")->groupBy('k')->pluck('a', 'k');
        $exp = Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$from, $to])->selectRaw("DATE_FORMAT(spent_on, '%Y-%m') k, sum(amount) a")->groupBy('k')->pluck('a', 'k');
        $sal = SalaryPayment::query()->where('status', 'valid')->whereBetween('paid_on', [$from, $to])->selectRaw("DATE_FORMAT(paid_on, '%Y-%m') k, sum(amount) a")->groupBy('k')->pluck('a', 'k');
        $months = collect(CarbonPeriod::create(CarbonImmutable::parse($from)->startOfMonth(), '1 month', CarbonImmutable::parse($to)->startOfMonth()))->map(fn ($d) => $d->format('Y-m'));
        $rows = $months->map(fn ($m) => ['key' => $m, 'fees' => (float) ($fees[$m] ?? 0), 'other' => (float) ($other[$m] ?? 0), 'expenses' => (float) ($exp[$m] ?? 0), 'salaries' => (float) ($sal[$m] ?? 0), 'net' => round((float) ($fees[$m] ?? 0) + (float) ($other[$m] ?? 0) - (float) ($exp[$m] ?? 0) - (float) ($sal[$m] ?? 0), 2)])->values();
        $billed = (float) FeeInvoice::query()->where('status', '!=', 'cancelled')->whereBetween('issue_date', [$from, $to])->sum('total');

        return ['rows' => $rows, 'fees' => $rows->sum('fees'), 'other' => $rows->sum('other'), 'expenses' => $rows->sum('expenses'), 'salaries' => $rows->sum('salaries'), 'net' => round($rows->sum('net'), 2), 'billed' => $billed,
            'outstanding' => round((float) FeeInvoice::query()->open()->sum(DB::raw('total - paid')), 2)];
    }

    private function exportRows(string $tab, array $d): array
    {
        return match ($tab) {
            'collection' => [['Period', 'Receipts', 'Collected', 'Discount'], collect($d['rows'])->map(fn ($r) => [$r['key'], $r['count'], $r['amount'], $r['discount']])],
            'pending' => [['Invoice', 'Student', 'Admission no.', 'Father', 'Class', 'For', 'Due date', 'Balance'], collect($d['rows'])->map(fn ($r) => [$r['invoice_no'], $r['student']['name'] ?? '', $r['student']['admission_no'] ?? '', $r['student']['father_name'] ?? '', $r['class'], $r['title'], $r['due_date'], $r['balance']])],
            'defaulters' => [['Student', 'Admission no.', 'Father', 'Class', 'Parent mobile', 'Unpaid invoices', 'Oldest due', 'Balance'], collect($d['rows'])->map(fn ($r) => [$r['student']['name'] ?? '', $r['student']['admission_no'] ?? '', $r['student']['father_name'] ?? '', $r['class'], $r['phone'] ?? '', $r['invoices'], $r['oldest'], $r['balance']])],
            'expenses' => [['Category', 'Entries', 'Amount'], collect($d['byCategory'])->map(fn ($r) => [$r['name'], $r['count'], $r['amount']])],
            'income' => [['Category', 'Entries', 'Amount'], collect([['Student fees', '', $d['fees']]])->merge(collect($d['byCategory'])->map(fn ($r) => [$r['name'], $r['count'], $r['amount']]))],
            'summary' => [['Month', 'Fees collected', 'Other income', 'Expenses', 'Salaries paid', 'Net'], collect($d['rows'])->map(fn ($r) => [$r['key'], $r['fees'], $r['other'], $r['expenses'], $r['salaries'], $r['net']])],
        };
    }

    private function download(string $name, string $format, array $head, $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows, $format) {
            $w = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues($head));
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', array_values($r))));
            }
            $w->close();
        }, "{$name}.{$format}");
    }
}
