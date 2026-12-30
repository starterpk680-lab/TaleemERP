<?php

namespace App\Core\Subscription;

use App\Core\Audit\AuditLogger;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All subscription rules in one place. State is computed from dates on every
 * request (so expiry works even if cron is late); institutions.subscription_*
 * columns are a cache for lists and reports, refreshed by sync().
 */
class SubscriptionService
{
    /** @var array<int, SubscriptionState> */
    private array $memo = [];

    public function __construct(private AuditLogger $audit) {}

    public function stateFor(Institution $institution): SubscriptionState
    {
        if (isset($this->memo[$institution->id])) {
            return $this->memo[$institution->id];
        }

        $plan = $institution->plan;
        $planName = $plan?->name;

        if ($institution->status !== Institution::STATUS_ACTIVE) {
            $current = $this->current($institution);

            return $this->memo[$institution->id] = new SubscriptionState(
                SubscriptionState::SUSPENDED, false, $current?->ends_at, null, $institution->plan_id, $planName, $institution->suspended_reason,
            );
        }

        $current = $this->current($institution);

        if ($current === null) {
            return $this->memo[$institution->id] = new SubscriptionState(SubscriptionState::LOCKED, false, null, null, $institution->plan_id, $planName);
        }

        $now = CarbonImmutable::now();
        $ends = CarbonImmutable::instance($current->ends_at);
        $graceEnds = $ends->addDays($current->grace_days);
        $warn = (int) config('taleem.subscription.expiring_warning_days', 7);

        if ($now->lt($ends)) {
            // Label by the period running today (a paid period may be queued after a trial).
            $running = Subscription::query()->where('institution_id', $institution->id)
                ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->orderByDesc('ends_at')->first() ?? $current;
            $status = $running->type === Subscription::TRIAL ? SubscriptionState::TRIAL : SubscriptionState::ACTIVE;

            return $this->memo[$institution->id] = new SubscriptionState($status, $now->diffInSeconds($ends) <= $warn * 86400, $ends, $graceEnds, $institution->plan_id, $planName);
        }

        $status = $now->lt($graceEnds) ? SubscriptionState::GRACE : SubscriptionState::LOCKED;

        return $this->memo[$institution->id] = new SubscriptionState($status, false, $ends, $graceEnds, $institution->plan_id, $planName);
    }

    /**
     * The subscription row that ends last — it defines how long access lasts.
     * Periods are always contiguous (each starts when the previous ends, or now),
     * so a queued future period still counts.
     */
    public function current(Institution $institution): ?Subscription
    {
        return Subscription::query()
            ->where('institution_id', $institution->id)
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->first();
    }

    public function startTrial(Institution $institution, Plan $plan, ?int $days = null, ?User $by = null): Subscription
    {
        $days ??= $plan->trial_days ?: (int) config('taleem.subscription.trial_days', 7);

        return $this->addPeriod($institution, $plan, Subscription::TRIAL, $days, 'Free trial started on approval', $by);
    }

    /**
     * The free trial counts from the owner's first sign-in, not from approval:
     * if the school still has only its approval trial, move it to start now
     * (same length). Called once, on the owner's first real sign-in.
     */
    public function startTrialClock(Institution $institution, ?User $by = null): bool
    {
        $periods = Subscription::query()->where('institution_id', $institution->id)->get();
        $trial = $periods->first();
        if ($periods->count() !== 1 || $trial->type !== Subscription::TRIAL || $trial->starts_at->isFuture()) {
            return false;
        }
        $seconds = (int) $trial->starts_at->diffInSeconds($trial->ends_at, true);
        $trial->forceFill(['starts_at' => now(), 'ends_at' => now()->addSeconds($seconds), 'note' => 'Free trial started at first sign-in'])->save();
        unset($this->memo[$institution->id]);
        $this->audit->log('trial_started', $institution, 'Free trial started at the owner\'s first sign-in (ends '.$trial->ends_at->timezone(config('taleem.timezone'))->format('d M Y').')', institutionId: $institution->id, userId: $by?->id);
        $this->sync($institution);

        return true;
    }

    /**
     * Extend access by $days. The new period starts when the current one ends
     * (or now, if it already ended), so paid days are never lost.
     */
    public function extend(Institution $institution, int $days, ?Plan $plan = null, string $type = Subscription::MANUAL, ?string $note = null, ?User $by = null, ?int $paymentId = null): Subscription
    {
        if ($days < 1 || $days > 1830) {
            throw ValidationException::withMessages(['days' => 'Extension must be between 1 and 1830 days.']);
        }

        return $this->addPeriod($institution, $plan ?? $institution->plan, $type, $days, $note, $by, $paymentId);
    }

    public function extendUntil(Institution $institution, CarbonImmutable $until, ?string $note, ?User $by): Subscription
    {
        $current = $this->current($institution);
        $start = $current && $current->ends_at->isFuture() ? CarbonImmutable::instance($current->ends_at) : CarbonImmutable::now();

        if ($until->lte($start)) {
            throw ValidationException::withMessages(['until' => 'The new end date must be after '.$start->format('d M Y').'.']);
        }

        return $this->extend($institution, (int) ceil($start->diffInSeconds($until) / 86400), null, Subscription::MANUAL, $note, $by);
    }

    public function changePlan(Institution $institution, Plan $plan, ?User $by = null): void
    {
        $old = $institution->plan?->name;
        $institution->forceFill(['plan_id' => $plan->id])->save();
        $institution->unsetRelation('plan');
        unset($this->memo[$institution->id]);
        $this->audit->log('plan_changed', $institution, "Plan changed from {$old} to {$plan->name}", institutionId: $institution->id, userId: $by?->id);
        $this->sync($institution);
    }

    public function approvePayment(SubscriptionPayment $payment, User $by, ?string $notes = null, ?int $days = null): Subscription
    {
        return DB::transaction(function () use ($payment, $by, $notes, $days) {
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== SubscriptionPayment::SUBMITTED) {
                throw ValidationException::withMessages(['payment' => 'This payment has already been reviewed.']);
            }

            $institution = $payment->institution;
            $plan = $payment->plan ?? $institution->plan;

            if ($plan && $institution->plan_id !== $plan->id) {
                $institution->forceFill(['plan_id' => $plan->id])->save();
                $institution->unsetRelation('plan');
            }

            $subscription = $this->extend($institution, $days ?? $payment->duration_days, $plan, Subscription::PAID, 'Payment '.$payment->transaction_ref.' approved', $by, $payment->id);

            $payment->forceFill([
                'status' => SubscriptionPayment::APPROVED,
                'verified_by' => $by->id,
                'verified_at' => now(),
                'verification_notes' => $notes,
                'subscription_id' => $subscription->id,
            ])->save();

            return $subscription;
        });
    }

    public function rejectPayment(SubscriptionPayment $payment, User $by, string $notes): void
    {
        if ($payment->status !== SubscriptionPayment::SUBMITTED) {
            throw ValidationException::withMessages(['payment' => 'This payment has already been reviewed.']);
        }

        $payment->forceFill([
            'status' => SubscriptionPayment::REJECTED,
            'verified_by' => $by->id,
            'verified_at' => now(),
            'verification_notes' => $notes,
        ])->save();
    }

    public function suspend(Institution $institution, string $reason, User $by): void
    {
        $institution->forceFill(['status' => Institution::STATUS_SUSPENDED, 'suspended_reason' => $reason, 'suspended_at' => now()])->save();
        $this->audit->log('suspended', $institution, 'Institution suspended: '.$reason, institutionId: $institution->id, userId: $by->id);
        $this->sync($institution);
    }

    public function reactivate(Institution $institution, User $by): void
    {
        $institution->forceFill(['status' => Institution::STATUS_ACTIVE, 'suspended_reason' => null, 'suspended_at' => null])->save();
        $this->audit->log('reactivated', $institution, 'Institution reactivated', institutionId: $institution->id, userId: $by->id);
        $this->sync($institution);
    }

    /** Refresh the cached status columns. */
    public function sync(Institution $institution): SubscriptionState
    {
        unset($this->memo[$institution->id]);
        $state = $this->stateFor($institution);

        $institution->forceFill([
            'subscription_status' => $state->cacheValue(),
            'subscription_ends_at' => $state->endsAt,
        ])->saveQuietly();

        return $state;
    }

    public function forget(Institution $institution): void
    {
        unset($this->memo[$institution->id]);
    }

    private function addPeriod(Institution $institution, ?Plan $plan, string $type, int $days, ?string $note, ?User $by, ?int $paymentId = null): Subscription
    {
        return DB::transaction(function () use ($institution, $plan, $type, $days, $note, $by, $paymentId) {
            // Lock the institution row so two approvals can't overlap periods.
            Institution::query()->whereKey($institution->id)->lockForUpdate()->first();

            $current = $this->current($institution);
            $start = $current && $current->ends_at->isFuture() ? CarbonImmutable::instance($current->ends_at) : CarbonImmutable::now();

            $subscription = Subscription::query()->create([
                'institution_id' => $institution->id,
                'plan_id' => $plan?->id,
                'type' => $type,
                'starts_at' => $start,
                'ends_at' => $start->addDays($days),
                'grace_days' => (int) config('taleem.subscription.grace_days', 3),
                'limits_snapshot' => $plan?->limits(),
                'note' => $note,
                'payment_id' => $paymentId,
                'created_by' => $by?->id,
            ]);

            if ($plan && ! $institution->plan_id) {
                $institution->forceFill(['plan_id' => $plan->id])->save();
            }

            $this->audit->log('subscription_added', $institution, ucfirst($type)." period of {$days} days until ".$subscription->ends_at->format('d M Y'), institutionId: $institution->id, userId: $by?->id);
            $this->sync($institution);

            return $subscription;
        });
    }
}
