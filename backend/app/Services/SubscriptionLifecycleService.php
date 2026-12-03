<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SubscriptionLifecycleService
{
    public const TRIAL_DAYS = 7;
    public const GRACE_DAYS = 3;

    public function activateTrial(Institution $institution, int $planId): Subscription
    {
        $now = Carbon::now();
        $trialEnds = $now->copy()->addDays(self::TRIAL_DAYS);

        return Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $planId,
            'billing_cycle' => 'monthly',
            'status' => 'trial',
            'trial_starts_at' => $now,
            'trial_ends_at' => $trialEnds,
            'grace_ends_at' => $trialEnds->copy()->addDays(self::GRACE_DAYS),
        ]);
    }

    public function syncStatus(Subscription $subscription): Subscription
    {
        if ($subscription->status === 'suspended') {
            return $subscription;
        }

        $now = Carbon::now();
        $expiry = $subscription->status === 'trial'
            ? $subscription->trial_ends_at
            : $subscription->ends_at;

        if (!$expiry) {
            return $subscription;
        }

        $graceEnd = $subscription->grace_ends_at ?? $expiry->copy()->addDays(self::GRACE_DAYS);

        if ($now->lte($expiry)) {
            return $subscription;
        }

        if ($now->lte($graceEnd) && $subscription->status !== 'grace_period') {
            $subscription->update(['status' => 'grace_period', 'grace_ends_at' => $graceEnd]);
        } elseif ($now->gt($graceEnd) && $subscription->status !== 'read_only') {
            $subscription->update(['status' => 'read_only', 'grace_ends_at' => $graceEnd]);
        }

        return $subscription->fresh();
    }

    public function approvePaymentAndRenew(SubscriptionPayment $payment, int $verifierUserId, ?string $notes = null): Subscription
    {
        return DB::transaction(function () use ($payment, $verifierUserId, $notes) {
            $lockedPayment = SubscriptionPayment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== 'pending') {
                throw new \RuntimeException('Payment has already been processed.');
            }

            $lockedPayment->update([
                'status' => 'approved',
                'verified_by' => $verifierUserId,
                'verified_at' => Carbon::now(),
                'notes' => $notes ?? $lockedPayment->notes,
            ]);

            $subscription = Subscription::where('id', $lockedPayment->subscription_id)->lockForUpdate()->firstOrFail();
            $now = Carbon::now();
            $baseDate = ($subscription->ends_at && $subscription->ends_at->gt($now))
                ? $subscription->ends_at->copy()
                : $now->copy();

            $newEnd = $lockedPayment->billing_cycle === 'yearly'
                ? $baseDate->addYear()
                : $baseDate->addMonth();

            $subscription->update([
                'plan_id' => $lockedPayment->plan_id,
                'billing_cycle' => $lockedPayment->billing_cycle,
                'status' => 'active',
                'starts_at' => $subscription->starts_at ?? $now,
                'ends_at' => $newEnd,
                'grace_ends_at' => $newEnd->copy()->addDays(self::GRACE_DAYS),
            ]);

            return $subscription->fresh();
        });
    }
}
