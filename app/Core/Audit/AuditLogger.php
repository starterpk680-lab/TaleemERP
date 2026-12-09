<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AuditLogger
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        ?array $old = null,
        ?array $new = null,
        ?int $institutionId = null,
        ?int $userId = null,
    ): void {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            AuditLog::query()->create([
                'institution_id' => $institutionId
                    ?? $this->tenant->id()
                    ?? ($subject?->getAttribute('institution_id') !== null ? (int) $subject->getAttribute('institution_id') : null),
                'user_id' => $userId ?? Auth::id(),
                'impersonator_id' => session()->isStarted() ? session('impersonator_id') : null,
                'action' => $action,
                'auditable_type' => $subject ? $subject->getMorphClass() : null,
                'auditable_id' => $subject?->getKey(),
                'description' => $description ? Str::limit($description, 250) : null,
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            ]);
        } catch (Throwable $e) {
            // Auditing must never break the user's action; report and continue.
            Log::error('Audit log write failed', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
