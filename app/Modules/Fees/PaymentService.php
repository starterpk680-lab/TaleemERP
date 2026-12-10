<?php

namespace App\Modules\Fees;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Fees\FeePaymentAllocation;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fee collection. One counter transaction may pay invoices of several
 * brothers and sisters: each child gets their own payment (receipt number)
 * and all of them share a receipt group, printed as one receipt.
 * Payments are never edited or deleted — a mistake is reversed.
 */
class PaymentService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private SequenceGenerator $numbers) {}

    /**
     * @param  array<int|string, array{amount?: float|string|null, discount?: float|string|null}>  $lines  invoice_id => amounts
     * @param  array{paid_on: string, method: string, reference?: string|null, note?: string|null, discount_reason?: string|null}  $meta
     * @return Collection<int, FeePayment>
     */
    public function collect(array $lines, array $meta, User $by): Collection
    {
        $lines = collect($lines)->map(fn ($l) => ['amount' => round((float) ($l['amount'] ?? 0), 2), 'discount' => round((float) ($l['discount'] ?? 0), 2)])
            ->filter(fn ($l) => $l['amount'] > 0 || $l['discount'] > 0);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Enter the amount received for at least one invoice.']);
        }
        if ($lines->contains(fn ($l) => $l['amount'] < 0 || $l['discount'] < 0)) {
            throw ValidationException::withMessages(['lines' => 'Amounts cannot be negative.']);
        }
        $discountTotal = $lines->sum('discount');
        if ($discountTotal > 0) {
            if (! ($by->is_owner || $by->hasPermission('fees.discount'))) {
                throw ValidationException::withMessages(['discount_reason' => 'You are not allowed to give discounts.']);
            }
            if (blank($meta['discount_reason'] ?? null)) {
                throw ValidationException::withMessages(['discount_reason' => 'Give a reason for the discount.']);
            }
        }
        if ($meta['paid_on'] > LocalDate::today()->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => 'The payment date cannot be in the future.']);
        }

        return DB::transaction(function () use ($lines, $meta, $by) {
            $institution = $this->tenant->require();
            $invoices = FeeInvoice::query()->whereIn('id', $lines->keys()->map(fn ($k) => (int) $k))->lockForUpdate()->get()->keyBy('id');
            if ($invoices->count() !== $lines->count()) {
                throw ValidationException::withMessages(['lines' => 'An invoice was not found. Reload the page.']);
            }
            foreach ($lines as $id => $l) {
                $inv = $invoices[(int) $id];
                if ($inv->status === 'cancelled' || $inv->status === 'paid') {
                    throw ValidationException::withMessages(['lines' => "Invoice {$inv->invoice_no} is already ".($inv->status === 'paid' ? 'paid' : 'cancelled').'. Reload the page.']);
                }
                if ($inv->balance() + 0.001 < $l['amount'] + $l['discount']) {
                    throw ValidationException::withMessages(["lines.{$id}" => 'More than the Rs '.number_format($inv->balance())." due on {$inv->invoice_no}."]);
                }
            }

            $prefix = (string) $this->settings->get($institution, 'receipts.prefix', 'RCP-');
            $group = null;
            $payments = collect();
            foreach ($lines->groupBy(fn ($l, $id) => $invoices[(int) $id]->student_id, preserveKeys: true) as $studentId => $studentLines) {
                $receiptNo = $this->numbers->next('receipt', $institution->id, $prefix, 6);
                $group ??= $receiptNo;
                $first = $invoices[(int) $studentLines->keys()->first()];
                $payment = new FeePayment([
                    'student_id' => $studentId, 'receipt_no' => $receiptNo, 'receipt_group' => $group, 'paid_on' => $meta['paid_on'],
                    'amount' => $studentLines->sum('amount'), 'discount' => $studentLines->sum('discount'),
                    'discount_reason' => $studentLines->sum('discount') > 0 ? $meta['discount_reason'] : null,
                    'method' => $meta['method'], 'reference' => $meta['reference'] ?? null, 'note' => $meta['note'] ?? null, 'received_by' => $by->id,
                ]);
                $payment->forceFill(['branch_id' => $first->branch_id])->save();
                foreach ($studentLines as $invoiceId => $l) {
                    FeePaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => (int) $invoiceId, 'amount' => $l['amount'], 'discount' => $l['discount']]);
                    $invoices[(int) $invoiceId]->recalculate();
                }
                $payments->push($payment);
            }

            return $payments;
        });
    }

    /** Reverse every payment on a receipt. The original stays on record. */
    public function reverse(string $receiptGroup, string $reason, User $by): int
    {
        return DB::transaction(function () use ($receiptGroup, $reason, $by) {
            $payments = FeePayment::query()->where('receipt_group', $receiptGroup)->where('status', 'valid')->lockForUpdate()->get();
            if ($payments->isEmpty()) {
                throw ValidationException::withMessages(['receipt' => 'This receipt is already reversed.']);
            }
            foreach ($payments as $p) {
                $p->forceFill(['status' => 'reversed', 'reversed_at' => now(), 'reversed_by' => $by->id, 'reverse_reason' => $reason])->save();
                foreach (FeeInvoice::query()->whereIn('id', $p->allocations()->pluck('invoice_id'))->get() as $inv) {
                    $inv->recalculate();
                }
            }

            return $payments->count();
        });
    }
}
