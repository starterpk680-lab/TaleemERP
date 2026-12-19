<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function stop(Request $request, AuditLogger $audit): RedirectResponse
    {
        $adminId = $request->session()->pull('impersonator_id');
        $admin = $adminId ? User::query()->find($adminId) : null;
        abort_unless($admin?->isSuperAdmin(), 403);

        $institutionId = $request->user()?->institution_id;
        $audit->log('impersonation_stopped', $request->user(), "{$admin->name} stopped viewing as {$request->user()?->name}", institutionId: $institutionId, userId: $admin->id);

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return $institutionId
            ? redirect()->route('admin.institutions.show', $institutionId)
            : redirect()->route('admin.dashboard');
    }
}
