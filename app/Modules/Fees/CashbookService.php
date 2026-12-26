<?php

namespace App\Modules\Fees;

use App\Models\Accounts\Expense;
use App\Models\Accounts\Income;
use App\Models\Fees\FeePayment;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cashbook built from the source records (no separate ledger to drift):
 * fee receipts and other income in; approved expenses, salaries, salary
 * advances and receipt reversals out. Branch-scoped through the models.
 */
class CashbookService
{
    /** @return array{opening: float, closing: float, in: float, out: float, rows: list<array<string, mixed>>, byMethod: array<string, float>} */
    public function between(string $from, string $to, ?string $method = null): array
    {
        $opening = $this->balanceBefore($from, $method);
        $rows = $this->entries($from, $to, $method)->sortBy([['date', 'asc'], ['order', 'asc']])->values();
        $running = $opening;
        $rows = $rows->map(function ($r) use (&$running) {
            $running = round($running + $r['in'] - $r['out'], 2);

            return [...$r, 'balance' => $running];
        });
        $in = round($rows->sum('in'), 2);
        $out = round($rows->sum('out'), 2);

        return [
            'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => round($opening + $in - $out, 2), 'rows' => $rows->all(),
            'byMethod' => $rows->groupBy('method')->map(fn ($g) => round($g->sum('in') - $g->sum('out'), 2))->all(),
        ];
    }

    /** Start of a local (Pakistan) day as a UTC timestamp string, for timestamp columns. */
    private function utc(string $date, bool $end = false): string
    {
        $d = CarbonImmutable::parse($date, config('taleem.timezone'));

        return ($end ? $d->endOfDay() : $d->startOfDay())->utc()->toDateTimeString();
    }

    private function balanceBefore(string $date, ?string $method): float
    {
        $m = fn ($q) => $method ? $q->where('method', $method) : $q;
        $fees = (float) $m(FeePayment::query()->where('paid_on', '<', $date))->sum('amount');
        $reversed = (float) $m(FeePayment::query()->where('status', 'reversed')->where('reversed_at', '<', $this->utc($date)))->sum('amount');
        $income = (float) $m(Income::query()->where('received_on', '<', $date))->sum('amount');
        $expense = (float) $m(Expense::query()->where('status', 'approved')->where('spent_on', '<', $date))->sum('amount');
        $salaries = (float) $m(SalaryPayment::query()->where('paid_on', '<', $date))->sum('amount');
        $salaryReversed = (float) $m(SalaryPayment::query()->where('status', 'reversed')->where('reversed_at', '<', $this->utc($date)))->sum('amount');
        $advances = (float) $m(SalaryAdvance::query()->where('status', '!=', 'cancelled')->where('given_on', '<', $date))->sum('amount');

        return round($fees - $reversed + $income - $expense - $salaries + $salaryReversed - $advances, 2);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function entries(string $from, string $to, ?string $method): Collection
    {
        $m = fn ($q) => $method ? $q->where('method', $method) : $q;
        $out = collect();
        foreach ($m(FeePayment::query()->whereBetween('paid_on', [$from, $to])->where('amount', '>', 0))->with('student:id,name,admission_no')->get() as $p) {
            $out->push(['date' => $p->paid_on->toDateString(), 'order' => 1, 'type' => 'fee', 'ref' => $p->receipt_no, 'description' => "Fee · {$p->student?->name} ({$p->student?->admission_no})", 'method' => $p->method, 'in' => (float) $p->amount, 'out' => 0.0, 'link' => ['receipt', $p->receipt_group]]);
        }
        foreach ($m(FeePayment::query()->where('status', 'reversed')->whereBetween('reversed_at', [$this->utc($from), $this->utc($to, true)])->where('amount', '>', 0))->with('student:id,name')->get() as $p) {
            $out->push(['date' => $p->reversed_at->timezone(config('taleem.timezone'))->toDateString(), 'order' => 2, 'type' => 'reversal', 'ref' => $p->receipt_no, 'description' => "Receipt reversed · {$p->student?->name} · {$p->reverse_reason}", 'method' => $p->method, 'in' => 0.0, 'out' => (float) $p->amount, 'link' => ['receipt', $p->receipt_group]]);
        }
        foreach ($m(Income::query()->whereBetween('received_on', [$from, $to]))->with('category:id,name')->get() as $i) {
            $out->push(['date' => $i->received_on->toDateString(), 'order' => 3, 'type' => 'income', 'ref' => 'INC-'.$i->id, 'description' => trim(($i->category?->name ?? 'Income').($i->payer ? " · {$i->payer}" : '').($i->description ? " · {$i->description}" : '')), 'method' => $i->method, 'in' => (float) $i->amount, 'out' => 0.0, 'link' => null]);
        }
        foreach ($m(Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$from, $to]))->with('category:id,name')->get() as $e) {
            $out->push(['date' => $e->spent_on->toDateString(), 'order' => 4, 'type' => 'expense', 'ref' => 'EXP-'.$e->id, 'description' => trim(($e->category?->name ?? 'Expense').($e->payee ? " · {$e->payee}" : '').($e->description ? " · {$e->description}" : '')), 'method' => $e->method, 'in' => 0.0, 'out' => (float) $e->amount, 'link' => null]);
        }

        foreach ($m(SalaryPayment::query()->whereBetween('paid_on', [$from, $to]))->with(['employee:id,name,employee_no', 'payslip.run:id,period'])->get() as $p) {
            $out->push(['date' => $p->paid_on->toDateString(), 'order' => 5, 'type' => 'salary', 'ref' => 'SAL-'.$p->id, 'description' => "Salary · {$p->employee?->name}".($p->payslip?->run ? ' · '.$p->payslip->run->period : ''), 'method' => $p->method, 'in' => 0.0, 'out' => (float) $p->amount, 'link' => null]);
        }
        foreach ($m(SalaryPayment::query()->where('status', 'reversed')->whereBetween('reversed_at', [$this->utc($from), $this->utc($to, true)]))->with('employee:id,name')->get() as $p) {
            $out->push(['date' => $p->reversed_at->timezone(config('taleem.timezone'))->toDateString(), 'order' => 6, 'type' => 'reversal', 'ref' => 'SAL-'.$p->id, 'description' => "Salary payment reversed · {$p->employee?->name} · {$p->reverse_reason}", 'method' => $p->method, 'in' => (float) $p->amount, 'out' => 0.0, 'link' => null]);
        }
        foreach ($m(SalaryAdvance::query()->where('status', '!=', 'cancelled')->whereBetween('given_on', [$from, $to]))->with('employee:id,name')->get() as $a) {
            $out->push(['date' => $a->given_on->toDateString(), 'order' => 7, 'type' => 'advance', 'ref' => 'ADV-'.$a->id, 'description' => "Salary advance · {$a->employee?->name}".($a->reason ? " · {$a->reason}" : ''), 'method' => $a->method, 'in' => 0.0, 'out' => (float) $a->amount, 'link' => null]);
        }

        return $out;
    }
}
