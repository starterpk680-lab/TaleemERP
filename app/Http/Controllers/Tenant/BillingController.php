<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Files\FileStorage;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Phone\PhoneNumber;
use App\Core\Settings\PlatformSettings;
use App\Core\Subscription\PlanLimits;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PaymentSubmitted;
use App\Rules\PakistaniMobile;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Subscription & billing for the institution (always reachable, even when locked). */
class BillingController extends Controller
{
    public function __construct(private TenantContext $tenant, private SubscriptionService $subscriptions) {}

    public function show(Request $request, PlatformSettings $settings, PlanLimits $limits): Response
    {
        $institution = $this->tenant->require();
        $institution->load('plan');

        $accounts = [];
        foreach (SettingsController::PAYMENT_KEYS as $key) {
            $accounts[str_replace('payments.', '', $key)] = $settings->get($key);
        }

        return Inertia::render('tenant/billing', [
            'subscription' => $this->subscriptions->stateFor($institution)->toArray(),
            'plan' => $institution->plan?->only(['id', 'name', 'description', 'duration_days', 'max_students', 'max_staff', 'max_branches', 'storage_mb']),
            'usage' => $limits->usage($institution),
            'plans' => Plan::query()->active()->where(fn ($q) => $q->where('is_public', true)->orWhere('id', $institution->plan_id))->orderBy('sort_order')->get(['id', 'name', 'duration_days']),
            'accounts' => array_filter($accounts),
            // "Which plan has this feature?" when an owner clicks a locked menu item.
            'feature' => $this->featureInfo((string) $request->query('feature', ''), $institution),
            'methods' => SubscriptionPayment::METHODS,
            'canPay' => $request->user()->hasPermission('billing.pay'),
            'payments' => SubscriptionPayment::query()->where('institution_id', $institution->id)->latest()->limit(30)->get()
                ->map(fn (SubscriptionPayment $p) => [
                    'uuid' => $p->uuid, 'amount' => (float) $p->amount, 'method' => SubscriptionPayment::METHODS[$p->method] ?? $p->method,
                    'transaction_ref' => $p->transaction_ref, 'duration_days' => $p->duration_days, 'paid_on' => $p->paid_on?->toDateString(),
                    'status' => $p->status, 'verification_notes' => $p->status === 'rejected' ? $p->verification_notes : null,
                    'created_at' => $p->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /** @return array{name: string, description: string, plans: list<string>}|null */
    private function featureInfo(string $key, $institution): ?array
    {
        $module = PermissionRegistry::modules()[$key] ?? null;
        if ($module === null || $institution->hasModule($key)) {
            return null;
        }
        $plans = Plan::query()->active()->where('is_public', true)->orderBy('sort_order')->get()
            ->filter(fn (Plan $p) => in_array($key, $p->moduleKeys(), true))->pluck('name')->values()->all();

        return ['name' => $module['name'], 'description' => $module['description'], 'plans' => $plans];
    }

    public function storePayment(Request $request, FileStorage $files): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('billing.pay'), 403);
        $institution = $this->tenant->require();

        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('status', 'active')],
            'duration_days' => ['required', 'integer', Rule::in([30, 90, 180, 365])],
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'method' => ['required', Rule::in(array_keys(SubscriptionPayment::METHODS))],
            'transaction_ref' => ['required', 'string', 'max:100'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()->toDateString(), 'after:-1 year'],
            'payer_name' => ['nullable', 'string', 'max:120'],
            'payer_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receipt' => ['required', 'file', 'max:5120'],
        ], ['receipt.required' => 'Please attach a screenshot or photo of the payment receipt.']);

        if (SubscriptionPayment::query()->where('institution_id', $institution->id)->where('transaction_ref', $data['transaction_ref'])->where('status', '!=', 'rejected')->exists()) {
            return back()->withErrors(['transaction_ref' => 'A payment with this transaction ID was already submitted.']);
        }

        $receipt = $files->store($request->file('receipt'), 'document', 'receipt');

        $payment = SubscriptionPayment::query()->create([
            ...collect($data)->except('receipt')->all(),
            'institution_id' => $institution->id,
            'payer_phone' => PhoneNumber::normalize($data['payer_phone'] ?? null),
            'receipt_file_id' => $receipt->id,
            'submitted_by' => $request->user()->id,
        ]);

        try {
            Notification::send(User::query()->where('user_type', User::TYPE_SUPER_ADMIN)->whereNull('institution_id')->get(), new PaymentSubmitted($payment));
        } catch (Throwable $e) {
            report($e);
        }

        $this->toast('Payment submitted. We will verify it and renew your subscription — usually within one working day.');

        return back();
    }
}
