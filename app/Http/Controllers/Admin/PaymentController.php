<?php

namespace App\Http\Controllers\Admin;

use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Notifications\PaymentReviewed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Manual verification of JazzCash / Easypaisa / bank payments. */
class PaymentController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'submitted');

        $items = SubscriptionPayment::query()
            ->with(['institution:id,name,slug', 'plan:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SubscriptionPayment $p) => $this->row($p));

        $counts = SubscriptionPayment::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/payments/index', [
            'items' => $items,
            'filters' => ['status' => $status],
            'counts' => ['submitted' => (int) ($counts['submitted'] ?? 0), 'approved' => (int) ($counts['approved'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
        ]);
    }

    public function show(SubscriptionPayment $payment): Response
    {
        $payment->load(['institution.plan', 'plan', 'receipt', 'submitter:id,name', 'verifier:id,name']);
        $state = $this->subscriptions->stateFor($payment->institution);

        return Inertia::render('admin/payments/show', [
            'payment' => [
                ...$this->row($payment),
                'payer_name' => $payment->payer_name,
                'payer_phone' => PhoneNumber::display($payment->payer_phone),
                'notes' => $payment->notes,
                'verification_notes' => $payment->verification_notes,
                'submitter' => $payment->submitter?->name,
                'verifier' => $payment->verifier?->name,
                'verified_at' => $payment->verified_at?->toIso8601String(),
                'receipt' => $payment->receipt ? [
                    'url' => route('files.show', $payment->receipt->uuid),
                    'mime' => $payment->receipt->mime,
                    'name' => $payment->receipt->original_name,
                ] : null,
            ],
            'subscription' => $state->toArray(),
        ]);
    }

    public function approve(Request $request, SubscriptionPayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:1830'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $sub = $this->subscriptions->approvePayment($payment, $request->user(), $data['notes'] ?? null, (int) $data['days']);
        $this->notifyOwner($payment->fresh());
        $this->toast('Payment approved. Subscription runs until '.$sub->ends_at->timezone(config('taleem.timezone'))->format('d M Y').'.');

        return redirect()->route('admin.payments.index');
    }

    public function reject(Request $request, SubscriptionPayment $payment): RedirectResponse
    {
        $data = $request->validate(['notes' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->subscriptions->rejectPayment($payment, $request->user(), $data['notes']);
        $this->notifyOwner($payment->fresh());
        $this->toast('Payment rejected and the institution notified.', 'warning');

        return redirect()->route('admin.payments.index');
    }

    /** @return array<string, mixed> */
    private function row(SubscriptionPayment $p): array
    {
        return [
            'uuid' => $p->uuid,
            'institution' => $p->institution?->only(['id', 'name', 'slug']),
            'plan' => $p->plan?->name,
            'amount' => (float) $p->amount,
            'method' => SubscriptionPayment::METHODS[$p->method] ?? $p->method,
            'transaction_ref' => $p->transaction_ref,
            'duration_days' => $p->duration_days,
            'paid_on' => $p->paid_on?->toDateString(),
            'status' => $p->status,
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    private function notifyOwner(SubscriptionPayment $payment): void
    {
        try {
            $payment->institution->owner?->notify(new PaymentReviewed($payment));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
