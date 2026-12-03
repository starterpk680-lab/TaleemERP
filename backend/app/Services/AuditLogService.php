<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogService
{
    public function record(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $institutionId = null,
        ?int $branchId = null,
        ?Request $request = null
    ): AuditLog {
        return AuditLog::create([
            'institution_id' => $institutionId ?? (app()->bound('current_institution_id') ? app('current_institution_id') : null),
            'branch_id' => $branchId ?? (app()->bound('current_branch_id') ? app('current_branch_id') : null),
            'user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values_json' => $oldValues,
            'new_values_json' => $newValues,
            'ip_address' => $request?->ip(),
        ]);
    }
}
