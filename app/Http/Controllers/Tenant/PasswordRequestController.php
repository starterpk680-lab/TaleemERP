<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\PasswordRequests;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Students\PortalLogins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/** People → Password requests: who asked for a new password, or is locked out, and one button to help. */
class PasswordRequestController extends Controller
{
    public function __construct(private TenantContext $tenant, private PasswordRequests $requests, private AuditLogger $audit) {}

    public function index(Request $request): Response|JsonResponse
    {
        $users = $this->requests->openFor($request->user());
        $children = $this->requests->childrenOf($users);

        return $this->respondPage($request, 'tenant/users/password-requests', [
            'requests' => $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'role' => $u->roleLabel(), 'children' => $children[$u->id] ?? null,
                'login' => $u->signInName(), 'phone' => PhoneNumber::display($u->phone),
                'asked_at' => $u->password_requested_at?->toIso8601String(), 'locked' => $u->isLocked(),
            ])->values(),
        ]);
    }

    /**
     * Always a new password of their own, never the school's default one: anybody can type someone
     * else's number under "Forgot password", and many people know the default. The app gets it in this
     * one answer; it is written down nowhere, so there is no Idempotency-Key on that route.
     */
    public function reset(Request $request, int $user): RedirectResponse|JsonResponse
    {
        $model = $this->find($request, $user);
        $password = PortalLogins::readablePassword();
        UserController::applyReset($model, $password);
        $this->audit->log('password_reset_by_admin', $model, "Password reset for {$model->name} (asked for)");
        $credentials = ['name' => $model->name, 'login' => $model->signInName(), 'password' => $password, 'default' => false, 'phone' => $model->phone,
            'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])];
        $message = "New password for {$model->name} is ready.";
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'credentials' => $credentials])->header('Cache-Control', 'no-store, private');
        }
        $request->session()->flash('credentials', $credentials);

        return $this->respondDone($request, $message);
    }

    /** Not needed: nothing changes for the person. */
    public function dismiss(Request $request, int $user): RedirectResponse|JsonResponse
    {
        $model = $this->find($request, $user);
        PasswordRequests::close($model);
        $this->audit->log('password_request_closed', $model, "Password request of {$model->name} closed without a reset");

        return $this->respondDone($request, 'Removed from the list. The password did not change.');
    }

    private function find(Request $request, int $id): User
    {
        return $this->requests->openFor($request->user())->firstWhere('id', $id) ?? abort(404);
    }
}
