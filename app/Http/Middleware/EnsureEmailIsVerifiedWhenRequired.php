<?php

namespace App\Http\Middleware;

use App\Core\Settings\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email verification, switched on/off by Super Admin
 * (platform setting auth.require_email_verification). Users without an email
 * (e.g. students with a username) are never blocked.
 */
class EnsureEmailIsVerifiedWhenRequired
{
    public function __construct(private PlatformSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && ! $user->isSuperAdmin()
            && $user->is_owner // accounts made by a school never need confirming; only school owners do
            && $this->settings->get('auth.require_email_verification')
            && ! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
