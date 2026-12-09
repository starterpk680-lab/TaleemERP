<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant, BranchContext $branch): Response
    {
        $institution = $tenant->require();

        $stats = [
            'team' => User::query()->inCurrentTenant()->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])->count(),
            'branches' => Branch::query()->count(),
            'roles' => Role::query()->inCurrentTenant()->count(),
        ];

        $activity = $request->user()->hasPermission('audit.view')
            ? AuditLog::query()->forInstitution($institution->id)->latest('id')->limit(8)->get()
            : collect();
        $names = User::query()->inCurrentTenant()->whereIn('id', $activity->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('tenant/dashboard', [
            'stats' => $stats,
            'activeBranch' => $branch->get()?->only(['id', 'name', 'code']),
            'canViewActivity' => $request->user()->hasPermission('audit.view'),
            'activity' => $activity->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'subject' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'user' => $names[$log->user_id] ?? null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
