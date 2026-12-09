<?php

namespace App\Core\Subscription;

use Carbon\CarbonImmutable;

/**
 * Point-in-time access state of an institution.
 *
 *  trial / active  → full access (expiring = within the warning window)
 *  grace           → subscription ended; read-only for `grace_days`
 *  locked          → grace over; only billing/renewal pages
 *  suspended       → paused by Super Admin; only billing/renewal pages
 */
final class SubscriptionState
{
    public const TRIAL = 'trial';

    public const ACTIVE = 'active';

    public const GRACE = 'grace';

    public const LOCKED = 'locked';

    public const SUSPENDED = 'suspended';

    public function __construct(
        public readonly string $status,
        public readonly bool $expiring,
        public readonly ?CarbonImmutable $endsAt,
        public readonly ?CarbonImmutable $graceEndsAt,
        public readonly ?int $planId,
        public readonly ?string $planName,
        public readonly ?string $suspendedReason = null,
    ) {}

    public function canWrite(): bool
    {
        return in_array($this->status, [self::TRIAL, self::ACTIVE], true);
    }

    public function canRead(): bool
    {
        return $this->canWrite() || $this->status === self::GRACE;
    }

    public function isBlocked(): bool
    {
        return in_array($this->status, [self::LOCKED, self::SUSPENDED], true);
    }

    /** Value cached on institutions.subscription_status for lists & reports. */
    public function cacheValue(): string
    {
        // Trials keep their own label; "expiring" marks a paid period ending soon.
        return $this->expiring && $this->status === self::ACTIVE ? 'expiring' : $this->status;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'expiring' => $this->expiring,
            'ends_at' => $this->endsAt?->toIso8601String(),
            'grace_ends_at' => $this->graceEndsAt?->toIso8601String(),
            'days_left' => $this->endsAt ? max(0, (int) ceil(now()->diffInSeconds($this->endsAt, false) / 86400)) : null,
            'grace_days_left' => $this->graceEndsAt ? max(0, (int) ceil(now()->diffInSeconds($this->graceEndsAt, false) / 86400)) : null,
            'plan' => $this->planName,
            'can_write' => $this->canWrite(),
            'suspended_reason' => $this->suspendedReason,
        ];
    }
}
