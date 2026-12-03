<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstitutionAndSubscriptionController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function institutions(Request $request): JsonResponse
    {
        $query = Institution::with(['subscription.plan', 'branches']);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function updateInstitutionStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended'],
        ]);

        $institution = Institution::findOrFail($id);
        $oldStatus = $institution->status;
        $institution->update(['status' => $validated['status']]);

        $this->audit->record('update', 'Institution', $institution->id, ['status' => $oldStatus], ['status' => $validated['status']], $institution->id, null, $request);

        return response()->json(['message' => 'Institution status updated.', 'data' => $institution]);
    }

    public function updateInstitutionBilling(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['nullable', 'exists:subscription_plans,id'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
            'custom_fee_pkr' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $institution = Institution::with('subscription')->findOrFail($id);
        if ($institution->subscription && !empty($validated['plan_id'])) {
            $institution->subscription->update([
                'plan_id' => $validated['plan_id'],
                'billing_cycle' => $validated['billing_cycle'],
            ]);
        }

        $this->audit->record('update', 'InstitutionBilling', $institution->id, null, $validated, $institution->id, null, $request);

        return response()->json([
            'message' => 'Institution subscription fee and details saved.',
            'data' => $institution->fresh()->load('subscription.plan'),
        ]);
    }

    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => SubscriptionPlan::orderBy('sort_order')->get(),
        ]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'unique:subscription_plans,slug'],
            'description' => ['nullable', 'string'],
            'price_monthly_pkr' => ['required', 'numeric', 'min:0'],
            'price_yearly_pkr' => ['required', 'numeric', 'min:0'],
            'max_students' => ['required', 'integer', 'min:1'],
            'max_staff' => ['required', 'integer', 'min:1'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'storage_limit_mb' => ['required', 'integer', 'min:128'],
            'features_json' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $plan = SubscriptionPlan::create($validated);
        $this->audit->record('create', 'SubscriptionPlan', $plan->id, null, $validated, null, null, $request);

        return response()->json(['message' => 'Subscription plan created.', 'data' => $plan], 201);
    }

    public function updatePlan(Request $request, int $id): JsonResponse
    {
        $plan = SubscriptionPlan::findOrFail($id);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'price_monthly_pkr' => ['sometimes', 'numeric', 'min:0'],
            'price_yearly_pkr' => ['sometimes', 'numeric', 'min:0'],
            'max_students' => ['sometimes', 'integer', 'min:1'],
            'max_staff' => ['sometimes', 'integer', 'min:1'],
            'max_branches' => ['sometimes', 'integer', 'min:1'],
            'storage_limit_mb' => ['sometimes', 'integer', 'min:128'],
            'features_json' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);

        $old = $plan->toArray();
        $plan->update($validated);
        $this->audit->record('update', 'SubscriptionPlan', $plan->id, $old, $validated, null, null, $request);

        return response()->json(['message' => 'Plan updated.', 'data' => $plan]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $query = Subscription::with(['institution', 'plan']);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function extendSubscription(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $subscription = Subscription::findOrFail($id);
        $old = $subscription->toArray();

        $base = $subscription->ends_at && $subscription->ends_at->gt(Carbon::now())
            ? $subscription->ends_at->copy()
            : Carbon::now();

        $newEnd = $base->addDays($validated['days']);
        $subscription->update([
            'status' => 'active',
            'ends_at' => $newEnd,
            'grace_ends_at' => $newEnd->copy()->addDays(3),
        ]);

        $this->audit->record('update', 'Subscription', $subscription->id, $old, $subscription->toArray(), $subscription->institution_id, null, $request);

        return response()->json(['message' => 'Subscription extended.', 'data' => $subscription]);
    }

    public function toggleSubscriptionStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,read_only'],
        ]);

        $subscription = Subscription::findOrFail($id);
        $oldStatus = $subscription->status;
        $subscription->update(['status' => $validated['status']]);

        $this->audit->record('update', 'Subscription', $subscription->id, ['status' => $oldStatus], ['status' => $validated['status']], $subscription->institution_id, null, $request);

        return response()->json(['message' => 'Subscription status updated.', 'data' => $subscription]);
    }
}
