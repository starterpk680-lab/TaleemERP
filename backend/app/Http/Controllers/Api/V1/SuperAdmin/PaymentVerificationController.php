<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\SubscriptionPayment;
use App\Services\AuditLogService;
use App\Services\SubscriptionLifecycleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentVerificationController extends Controller
{
    public function __construct(
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly AuditLogService $audit
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = SubscriptionPayment::query();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($method = $request->query('payment_method')) {
            $query->where('payment_method', $method);
        }
        if ($search = $request->query('search')) {
            $query->where('transaction_ref', 'like', "%{$search}%");
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $payment = SubscriptionPayment::findOrFail($id);

        try {
            $subscription = $this->lifecycle->approvePaymentAndRenew(
                $payment,
                $request->user()->id,
                $validated['notes'] ?? null
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        Notification::create([
            'institution_id' => $payment->institution_id,
            'title' => 'Payment Verified — Subscription Active',
            'message' => "Payment {$payment->transaction_ref} (PKR {$payment->amount}) verified. Subscription active until {$subscription->ends_at?->toDateString()}.",
            'type' => 'payment_approved',
        ]);

        $this->audit->record(
            'approve',
            'SubscriptionPayment',
            $payment->id,
            ['status' => 'pending'],
            ['status' => 'approved', 'subscription_ends_at' => $subscription->ends_at],
            $payment->institution_id,
            null,
            $request
        );

        return response()->json([
            'message' => 'Payment verified and subscription renewed.',
            'data' => [
                'payment' => $payment->fresh(),
                'subscription' => $subscription,
            ],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $payment = SubscriptionPayment::findOrFail($id);
        if ($payment->status !== 'pending') {
            return response()->json(['message' => 'Payment has already been processed.'], 422);
        }

        $payment->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'verified_by' => $request->user()->id,
            'verified_at' => Carbon::now(),
        ]);

        Notification::create([
            'institution_id' => $payment->institution_id,
            'title' => 'Payment Verification Rejected',
            'message' => "Payment {$payment->transaction_ref} was rejected: {$validated['rejection_reason']}",
            'type' => 'payment_rejected',
        ]);

        $this->audit->record(
            'reject',
            'SubscriptionPayment',
            $payment->id,
            ['status' => 'pending'],
            ['status' => 'rejected', 'rejection_reason' => $validated['rejection_reason']],
            $payment->institution_id,
            null,
            $request
        );

        return response()->json(['message' => 'Payment rejected.', 'data' => $payment->fresh()]);
    }

    public function downloadProof(int $id): StreamedResponse|JsonResponse
    {
        $payment = SubscriptionPayment::findOrFail($id);
        if (!$payment->proof_path || !Storage::disk('local')->exists($payment->proof_path)) {
            return response()->json(['message' => 'Payment proof not found.'], 404);
        }

        return Storage::disk('local')->response($payment->proof_path);
    }
}
