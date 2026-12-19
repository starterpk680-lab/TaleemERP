<?php

namespace App\Core\Tenancy;

use App\Models\Institution;
use Closure;

/**
 * Holds the institution (tenant) for the current request or job.
 *
 * Security model: tenant models are scoped to the current tenant, and when
 * no tenant is set they return NOTHING ("fail closed") unless code has
 * explicitly entered platform mode via bypass(). Platform (Super Admin)
 * routes, seeders and console commands must opt in deliberately.
 */
class TenantContext
{
    private ?Institution $institution = null;

    private int $bypassDepth = 0;

    public function set(Institution $institution): void
    {
        $this->institution = $institution;
    }

    public function forget(): void
    {
        $this->institution = null;
    }

    /** Clear everything (start of every request / job). */
    public function reset(): void
    {
        $this->institution = null;
        $this->bypassDepth = 0;
    }

    public function get(): ?Institution
    {
        return $this->institution;
    }

    public function id(): ?int
    {
        return $this->institution?->getKey();
    }

    public function check(): bool
    {
        return $this->institution !== null;
    }

    public function require(): Institution
    {
        return $this->institution ?? throw new MissingTenantContext;
    }

    /** True while running platform-level code that may see all tenants. */
    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /** Enter platform mode for the rest of the request (Super Admin routes). */
    public function enterPlatformMode(): void
    {
        $this->bypassDepth++;
    }

    /**
     * Run a callback in platform mode (sees every tenant).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function bypass(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    /**
     * Run a callback as a given tenant, restoring the previous state after.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Institution $institution, Closure $callback): mixed
    {
        $previous = $this->institution;
        $previousDepth = $this->bypassDepth;
        $this->institution = $institution;
        $this->bypassDepth = 0;

        try {
            return $callback();
        } finally {
            $this->institution = $previous;
            $this->bypassDepth = $previousDepth;
        }
    }
}
