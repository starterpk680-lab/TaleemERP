<?php

namespace App\Core\Cache;

use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;

/**
 * A "data version" per school that changes whenever anything is written for that
 * school (attendance, fees, results, notices, settings…), plus one for writes outside a
 * school. Remembered app screens are only reused while the version is the same, so a
 * parent never sees an old screen after a change.
 *
 * Writes are noticed at the database level, so no save path can be forgotten. Tables
 * that change on every request but not what anyone sees (token "last used", outbox,
 * cache, idempotency keys) do not count. Audit records use their own connection.
 */
class DataVersion
{
    /** Tables whose writes do not change anything shown in the app. */
    private const IGNORE = ['personal_access_tokens', 'push_outbox', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'api_idempotency_keys', 'password_reset_tokens', 'migrations'];

    /** Keys already changed in this request; changed once more when the request ends. */
    private array $pending = [];

    private bool $hooked = false;

    public function __construct(private TenantContext $tenant) {}

    public function current(?int $institutionId): string
    {
        return $this->get('dv:t:'.($institutionId ?? 0)).'.'.$this->get('dv:g');
    }

    /** Called for every query; cheap when it is a read. */
    public function observe(QueryExecuted $event): void
    {
        if ($event->connectionName !== config('database.default')) {
            return;
        }
        $sql = ltrim($event->sql);
        if (! preg_match('/^(insert|update|delete|replace)\s+(?:ignore\s+)?(?:into\s+|from\s+)?[`"]?([a-z0-9_]+)/i', $sql, $m)) {
            return;
        }
        if (in_array(strtolower($m[2]), self::IGNORE, true)) {
            return;
        }
        $this->changed($this->tenant->id());
    }

    public function changed(?int $institutionId): void
    {
        $key = $institutionId ? 'dv:t:'.$institutionId : 'dv:g';
        if (isset($this->pending[$key])) {
            return;
        }
        $this->pending[$key] = true;
        $this->bump($key);
        // Again when the request ends, in case a screen was remembered between the
        // first write and the end of this request's transaction. Registered once: in
        // long-running processes the callback stays, so it only acts when something changed.
        if (! $this->hooked) {
            $this->hooked = true;
            app()->terminating(function () {
                foreach (array_keys($this->pending) as $k) {
                    $this->bump($k);
                }
                $this->pending = [];
            });
        }
    }

    private function bump(string $key): void
    {
        Cache::forever($key, bin2hex(random_bytes(6)));
    }

    private function get(string $key): string
    {
        $v = Cache::get($key);
        if ($v === null) {
            $v = bin2hex(random_bytes(6));
            Cache::forever($key, $v);
        }

        return (string) $v;
    }
}
