<?php

namespace App\Modules\Fees;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Fees\FeeGenerationRun;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeeInvoiceItem;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Institution;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fee invoices (vouchers): bulk/individual generation with duplicate
 * protection, cancellation, splitting into installments and late fees.
 */
class InvoiceService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private SequenceGenerator $numbers) {}

    /**
     * Students a generation run targets.
     *
     * @param  array{scope: string, class_id?: int|null, section_id?: int|null, student_ids?: list<int>}  $p
     */
    public function targetQuery(array $p, AcademicSession $session): Builder
    {
        $q = StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')
            ->whereHas('student', fn ($s) => $s->where('status', 'active')); // branch-scoped through Student
        match ($p['scope']) {
            'class' => $q->where('class_id', $p['class_id'] ?? 0),
            'section' => $q->where('section_id', $p['section_id'] ?? 0),
            'students' => $q->whereIn('student_id', $p['student_ids'] ?? []),
            default => null,
        };

        return $q;
    }

    /** Create a run record (counts targets) — processed now or by the queue. */
    public function createRun(array $p, AcademicSession $session, User $by): FeeGenerationRun
    {
        $total = $this->targetQuery($p, $session)->count();
        if ($total === 0) {
            throw ValidationException::withMessages(['scope' => 'No active students match this selection.']);
        }

        return FeeGenerationRun::query()->create([
            'kind' => $p['kind'], 'period' => $p['kind'] === 'monthly' ? $p['period'] : null, 'title' => $p['title'],
            'params' => [...$p, 'session_id' => $session->id], 'status' => 'queued', 'total' => $total, 'created_by' => $by->id,
        ]);
    }

    /** Process a run in chunks, updating its progress. Safe to call again (duplicates are skipped). */
    public function processRun(FeeGenerationRun $run): void
    {
        $p = $run->params;
        $session = AcademicSession::query()->findOrFail($p['session_id']);
        $by = User::query()->find($run->created_by);
        $run->update(['status' => 'running', 'processed' => 0, 'created' => 0, 'skipped' => 0]);
        $heads = FeeHead::query()->get()->keyBy('id');

        try {
            $this->targetQuery($p, $session)->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')])->orderBy('id')
                ->chunkById(100, function (Collection $enrollments) use ($run, $p, $heads, $by) {
                    $created = $skipped = 0;
                    foreach ($enrollments as $e) {
                        $this->forStudent($e, $p, $heads, $by, $run->id) ? $created++ : $skipped++;
                    }
                    $run->increment('processed', $enrollments->count(), ['created' => $run->created + $created, 'skipped' => $run->skipped + $skipped]);
                    $run->refresh();
                });
            $run->update(['status' => 'done']);
        } catch (\Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 480)]);
        }
    }

    /** @return bool true if an invoice was created */
    private function forStudent(StudentEnrollment $e, array $p, Collection $heads, ?User $by, ?int $runId): bool
    {
        $student = $e->student;
        $profiles = StudentFeeProfile::query()->where('student_id', $student->id)->get()->keyBy('fee_head_id');

        if ($p['kind'] === 'monthly') {
            $dedupe = 'monthly:'.$p['period'];
            $lines = $profiles->filter(fn ($pr) => ($heads[$pr->fee_head_id]->frequency ?? null) === 'monthly' && ($heads[$pr->fee_head_id]->is_active ?? false))
                ->map(fn ($pr) => ['fee_head_id' => $pr->fee_head_id, 'description' => $heads[$pr->fee_head_id]->name, 'amount' => (float) $pr->amount, 'discount' => round((float) $pr->amount - $pr->net(), 2), 'discount_reason' => $pr->discount_reason])
                ->values()->all();
        } else {
            $dedupe = 'one_off:'.Str::limit(Str::slug($p['title']), 40, '').':'.collect($p['heads'])->pluck('fee_head_id')->sort()->implode('-');
            $lines = [];
            foreach ($p['heads'] as $h) {
                $profile = $profiles[$h['fee_head_id']] ?? null;
                if (($h['source'] ?? 'profile') === 'profile') {
                    if (! $profile) {
                        continue; // student isn't charged this fee
                    }
                    $lines[] = ['fee_head_id' => $h['fee_head_id'], 'description' => $heads[$h['fee_head_id']]->name, 'amount' => (float) $profile->amount, 'discount' => round((float) $profile->amount - $profile->net(), 2), 'discount_reason' => $profile->discount_reason];
                } else {
                    $lines[] = ['fee_head_id' => $h['fee_head_id'], 'description' => $heads[$h['fee_head_id']]->name, 'amount' => (float) $h['amount'], 'discount' => 0, 'discount_reason' => null];
                }
            }
        }

        if ($lines === [] || collect($lines)->sum(fn ($l) => $l['amount'] - $l['discount']) <= 0) {
            return false;
        }
        if (FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $student->id)->where('dedupe_key', $dedupe)->exists()) {
            return false; // already generated
        }

        $this->create($student, $e, [
            'kind' => $p['kind'], 'period' => $p['kind'] === 'monthly' ? $p['period'] : null, 'dedupe_key' => $dedupe, 'title' => $p['title'],
            'issue_date' => $p['issue_date'], 'due_date' => $p['due_date'], 'run_id' => $runId,
        ], $lines, $by);

        return true;
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @param  list<array{fee_head_id: int|null, description: string, amount: float, discount: float, discount_reason: string|null}>  $lines
     */
    public function create(Student $student, ?StudentEnrollment $enrollment, array $attrs, array $lines, ?User $by): FeeInvoice
    {
        $institution = $this->tenant->require();

        return DB::transaction(function () use ($student, $enrollment, $attrs, $lines, $by, $institution) {
            $invoice = new FeeInvoice([
                ...$attrs, 'student_id' => $student->id, 'session_id' => $enrollment?->session_id, 'class_id' => $enrollment?->class_id, 'section_id' => $enrollment?->section_id,
                'invoice_no' => $this->numbers->next('invoice', $institution->id, (string) $this->settings->get($institution, 'fees.invoice_prefix', 'INV-'), 6),
                'created_by' => $by?->id,
            ]);
            $invoice->forceFill(['branch_id' => $student->branch_id])->save();
            foreach ($lines as $l) {
                $discount = round(min((float) $l['discount'], (float) $l['amount']), 2);
                FeeInvoiceItem::query()->create(['invoice_id' => $invoice->id, 'fee_head_id' => $l['fee_head_id'], 'description' => $l['description'], 'amount' => round((float) $l['amount'], 2), 'discount' => $discount, 'discount_reason' => $l['discount_reason'] ?? null, 'net' => round($l['amount'] - $discount, 2)]);
            }
            $invoice->recalculate();

            return $invoice;
        });
    }

    public function cancel(FeeInvoice $invoice, string $reason, User $by, bool $keepDedupe = false): void
    {
        if ($invoice->status === 'cancelled') {
            throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
        }
        if ((float) $invoice->paid > 0) {
            throw ValidationException::withMessages(['invoice' => 'Money has been received against this invoice. Reverse the receipt first, then cancel.']);
        }
        $invoice->forceFill([
            'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason,
            'dedupe_key' => $keepDedupe ? $invoice->dedupe_key : null, // a cancelled month can be generated again
        ])->save();
    }

    /**
     * Replace an unpaid invoice with installments.
     *
     * @param  list<array{due_date: string, amount: float}>  $parts
     * @return Collection<int, FeeInvoice>
     */
    public function split(FeeInvoice $invoice, array $parts, User $by): Collection
    {
        if ($invoice->status !== 'unpaid' || (float) $invoice->paid > 0) {
            throw ValidationException::withMessages(['installments' => 'Only an unpaid invoice can be split into installments.']);
        }
        $sum = round(array_sum(array_column($parts, 'amount')), 2);
        if (abs($sum - (float) $invoice->total) > 0.009) {
            throw ValidationException::withMessages(['installments' => 'The installments must add up to Rs '.number_format((float) $invoice->total).' (now Rs '.number_format($sum).').']);
        }

        return DB::transaction(function () use ($invoice, $parts, $by) {
            $n = count($parts);
            $enrollment = StudentEnrollment::query()->where('student_id', $invoice->student_id)->where('session_id', $invoice->session_id)->first();
            $children = collect();
            foreach (array_values($parts) as $i => $part) {
                $child = $this->create($invoice->student, $enrollment, [
                    'kind' => 'installment', 'period' => $invoice->period, 'title' => 'Installment '.($i + 1)." of {$n} · {$invoice->title}",
                    'issue_date' => LocalDate::today()->toDateString(), 'due_date' => $part['due_date'], 'parent_id' => $invoice->id,
                ], [['fee_head_id' => null, 'description' => 'Installment '.($i + 1)." of {$n} ({$invoice->invoice_no})", 'amount' => (float) $part['amount'], 'discount' => 0, 'discount_reason' => null]], $by);
                $children->push($child);
            }
            $this->cancel($invoice, "Split into {$n} installments", $by, keepDedupe: true);

            return $children;
        });
    }

    /**
     * Late fee rule from Settings → Fees, recalculated each day for open
     * invoices past their due date (+ grace days). Idempotent.
     */
    public function applyLateFees(Institution $institution, ?CarbonImmutable $today = null): int
    {
        $s = $this->settings->all($institution)['fees'];
        if ($s['late_fee_type'] === 'none' || (float) $s['late_fee_amount'] <= 0) {
            return 0;
        }
        $today ??= LocalDate::today();
        $grace = (int) $s['grace_days'];
        $changed = 0;
        FeeInvoice::query()->withoutGlobalScope('branch')->open()->whereDate('due_date', '<', $today->subDays($grace)->toDateString())
            ->chunkById(200, function ($invoices) use ($s, $today, $grace, &$changed) {
                foreach ($invoices as $inv) {
                    $days = (int) CarbonImmutable::parse($inv->due_date)->addDays($grace)->diffInDays($today);
                    $late = $s['late_fee_type'] === 'fixed' ? (float) $s['late_fee_amount'] : (float) $s['late_fee_amount'] * max(1, $days);
                    if ((float) $s['late_fee_max'] > 0) {
                        $late = min($late, (float) $s['late_fee_max']);
                    }
                    $late = round($late, 2);
                    if ($late > (float) $inv->late_fee) { // never reduce automatically (waive at the counter instead)
                        $inv->late_fee = $late;
                        $inv->recalculate();
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /** Lines for a student's monthly voucher (for the "individual" generator preview). */
    public function previewMonthly(Student $student): array
    {
        $heads = FeeHead::query()->get()->keyBy('id');

        return StudentFeeProfile::query()->where('student_id', $student->id)->get()
            ->filter(fn ($pr) => ($heads[$pr->fee_head_id]->frequency ?? null) === 'monthly')
            ->map(fn ($pr) => ['head' => $heads[$pr->fee_head_id]->name, 'amount' => (float) $pr->amount, 'net' => $pr->net()])->values()->all();
    }
}
