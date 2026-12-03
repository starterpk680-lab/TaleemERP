<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\FeeInvoice;
use App\Models\FeeInvoiceItem;
use App\Models\FeeLedgerEntry;
use App\Models\FeePayment;
use App\Models\FeeRefund;
use App\Models\Student;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeeManagementController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function dashboard(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $invoices = FeeInvoice::when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $totalBilled = (float) (clone $invoices)->sum('total_amount');
        $totalCollected = (float) (clone $invoices)->sum('paid_amount');
        $totalOutstanding = (float) (clone $invoices)->sum('balance_due');
        $defaultersCount = (clone $invoices)->where('balance_due', '>', 0)->where('due_date', '<', Carbon::now()->toDateString())->count();

        return response()->json([
            'data' => compact('totalBilled', 'totalCollected', 'totalOutstanding', 'defaultersCount'),
        ]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $query = FeeInvoice::with(['student:id,full_name,admission_no', 'items', 'payments'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($month = $request->query('billing_month')) {
            $query->where('billing_month', $month);
        }

        return response()->json($query->latest()->paginate(20));
    }

    public function generateMonthly(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'billing_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $students = Student::with('currentFeeAgreement')
            ->where('admission_status', 'enrolled')
            ->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        $createdCount = DB::transaction(function () use ($students, $validated, $request) {
            $count = 0;
            foreach ($students as $student) {
                $agreement = $student->currentFeeAgreement;
                if (!$agreement || (float) $agreement->computed_monthly_total <= 0) {
                    continue;
                }

                $exists = FeeInvoice::where('student_id', $student->id)
                    ->where('billing_month', $validated['billing_month'])
                    ->exists();
                if ($exists) {
                    continue;
                }

                $total = (float) $agreement->computed_monthly_total;
                $dueDay = str_pad((string) min(28, max(1, (int) $agreement->due_day)), 2, '0', STR_PAD_LEFT);
                $invoiceNo = 'INV-'.str_replace('-', '', $validated['billing_month']).'-'.$student->id;

                $invoice = FeeInvoice::create([
                    'branch_id' => $student->branch_id,
                    'student_id' => $student->id,
                    'invoice_no' => $invoiceNo,
                    'billing_month' => $validated['billing_month'],
                    'due_date' => "{$validated['billing_month']}-{$dueDay}",
                    'subtotal_amount' => $total,
                    'discount_amount' => 0,
                    'late_fine_amount' => 0,
                    'total_amount' => $total,
                    'paid_amount' => 0,
                    'balance_due' => $total,
                    'status' => 'unpaid',
                ]);

                FeeInvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'title' => "Monthly Fee ({$validated['billing_month']})",
                    'amount' => $total,
                ]);

                FeeLedgerEntry::create([
                    'branch_id' => $student->branch_id,
                    'student_id' => $student->id,
                    'entry_type' => 'debit',
                    'source_type' => 'invoice',
                    'source_id' => $invoice->id,
                    'amount' => $total,
                    'description' => "Monthly Fee Invoice {$invoiceNo}",
                    'created_by' => $request->user()->id,
                ]);

                $count++;
            }
            return $count;
        });

        return response()->json([
            'message' => "Generated {$createdCount} monthly fee invoice(s) for {$validated['billing_month']}.",
            'created_count' => $createdCount,
        ], 201);
    }

    public function collectPayment(Request $request, int $invoiceId): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:cash,bank_transfer,jazzcash,easypaisa'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($invoiceId, $validated, $request) {
            $invoice = FeeInvoice::where('id', $invoiceId)->lockForUpdate()->firstOrFail();
            $payAmount = round((float) $validated['amount'], 2);

            if ($payAmount > (float) $invoice->balance_due) {
                return ['error' => 'Payment exceeds remaining invoice balance.', 'status' => 422];
            }

            $receiptNo = 'RCPT-'.date('Ymd').'-'.random_int(1000, 9999);
            $payment = FeePayment::create([
                'branch_id' => $invoice->branch_id,
                'invoice_id' => $invoice->id,
                'student_id' => $invoice->student_id,
                'receipt_no' => $receiptNo,
                'amount' => $payAmount,
                'payment_method' => $validated['payment_method'],
                'reference_no' => $validated['reference_no'] ?? null,
                'paid_at' => Carbon::now(),
                'received_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            $newPaid = round((float) $invoice->paid_amount + $payAmount, 2);
            $newBalance = max(0, round((float) $invoice->total_amount - $newPaid, 2));
            $newStatus = $newBalance <= 0 ? 'paid' : 'partial';

            $invoice->update([
                'paid_amount' => $newPaid,
                'balance_due' => $newBalance,
                'status' => $newStatus,
            ]);

            FeeLedgerEntry::create([
                'branch_id' => $invoice->branch_id,
                'student_id' => $invoice->student_id,
                'entry_type' => 'credit',
                'source_type' => 'payment',
                'source_id' => $payment->id,
                'amount' => $payAmount,
                'description' => "Fee Receipt {$receiptNo} ({$validated['payment_method']})",
                'created_by' => $request->user()->id,
            ]);

            $this->audit->record('create', 'FeePayment', $payment->id, null, $payment->toArray(), $invoice->institution_id, $invoice->branch_id, $request);

            return ['payment' => $payment, 'invoice' => $invoice->fresh()];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json(['message' => 'Fee payment recorded.', 'data' => $result], 201);
    }

    public function refund(Request $request, int $paymentId): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $refund = DB::transaction(function () use ($paymentId, $validated, $request) {
            $payment = FeePayment::findOrFail($paymentId);
            $refundAmount = min((float) $validated['amount'], (float) $payment->amount);

            $refund = FeeRefund::create([
                'branch_id' => $payment->branch_id,
                'payment_id' => $payment->id,
                'student_id' => $payment->student_id,
                'amount' => $refundAmount,
                'reason' => $validated['reason'],
                'approved_by' => $request->user()->id,
            ]);

            FeeLedgerEntry::create([
                'branch_id' => $payment->branch_id,
                'student_id' => $payment->student_id,
                'entry_type' => 'debit',
                'source_type' => 'refund',
                'source_id' => $refund->id,
                'amount' => $refundAmount,
                'description' => "Refund for {$payment->receipt_no}: {$validated['reason']}",
                'created_by' => $request->user()->id,
            ]);

            $this->audit->record('create', 'FeeRefund', $refund->id, null, $refund->toArray(), $payment->institution_id, $payment->branch_id, $request);

            return $refund;
        });

        return response()->json(['message' => 'Refund recorded in immutable ledger.', 'data' => $refund], 201);
    }

    public function ledger(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $entries = FeeLedgerEntry::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->query('student_id'), fn ($q, $id) => $q->where('student_id', $id))
            ->latest()
            ->paginate(30);

        return response()->json($entries);
    }
}
