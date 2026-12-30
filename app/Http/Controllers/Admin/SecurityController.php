<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\AccountLock;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Super Admin → Security: accounts locked by wrong passwords, and accounts being tried. */
class SecurityController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): Response
    {
        $row = fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'login' => $u->email ?: $u->username ?: $u->phone,
            'has_email' => (bool) $u->email,
            'school' => $u->institution?->name,
            'role' => $u->roleLabel(),
            'locked_at' => $u->locked_at?->toIso8601String(),
            'failed' => (int) $u->failed_logins,
            'assessment' => AccountLock::assess($u->failed_login_log ?? []),
            'tries' => array_reverse(array_slice($u->failed_login_log ?? [], -AccountLock::LOCK_AT)),
        ];

        return Inertia::render('admin/security', [
            'locked' => User::query()->with('institution:id,name')->whereNotNull('locked_at')->latest('locked_at')->limit(200)->get()->map($row),
            'watch' => User::query()->with('institution:id,name')->whereNull('locked_at')->where('failed_logins', '>=', AccountLock::WARN_AT)->orderByDesc('failed_logins')->limit(100)->get()->map($row),
            'rules' => ['warn' => AccountLock::WARN_AT, 'lock' => AccountLock::LOCK_AT, 'hours' => AccountLock::WINDOW_HOURS, 'recipients' => AccountLock::alertRecipients()],
        ]);
    }

    /** Emails the person the normal "Forgot password" link; setting a new password unlocks the account. */
    public function sendResetLink(User $user): RedirectResponse
    {
        abort_if(! $user->email, 422, 'This account has no email. Ask the school to reset the password, or use Unlock.');
        $status = Password::sendResetLink(['email' => $user->email]);
        $this->audit->log('reset_link_sent', $user, "Super Admin sent a password reset link to {$user->name}", institutionId: $user->institution_id, userId: auth()->id());
        $this->toast($status === Password::RESET_LINK_SENT ? "Reset link sent to {$user->email}." : 'A link was sent a moment ago. Please wait a minute before sending another.', $status === Password::RESET_LINK_SENT ? 'success' : 'warning');

        return back();
    }

    /** Unlock without a new password, e.g. after confirming with the person that it was them. */
    public function unlock(User $user): RedirectResponse
    {
        AccountLock::unlock($user);
        $this->audit->log('account_unlocked', $user, "Super Admin unlocked {$user->name}", institutionId: $user->institution_id, userId: auth()->id());
        $this->toast("{$user->name} can sign in again.");

        return back();
    }
}
