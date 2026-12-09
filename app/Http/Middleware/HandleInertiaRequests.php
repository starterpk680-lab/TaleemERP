<?php

namespace App\Http\Middleware;

use App\Core\Appearance\AppearanceService;
use App\Core\Phone\PhoneNumber;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'timezone' => config('taleem.timezone'),
                'currency' => config('taleem.currency'),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'phone' => PhoneNumber::display($user->phone),
                    'user_type' => $user->user_type,
                    'is_owner' => (bool) $user->is_owner,
                    'is_super_admin' => $user->isSuperAdmin(),
                ] : null,
                // Convenience for the UI only; the server re-checks every action.
                'can' => fn () => $user ? array_keys($user->effectivePermissions()) : [],
                'impersonating' => (bool) $request->session()->get('impersonator_id'),
            ],
            'theme' => fn () => (function () {
                $tokens = app(AppearanceService::class)->tokens();

                return ['allow_toggle' => $tokens['theme']['allow_toggle'], 'default' => $tokens['theme']['default']];
            })(),
            'flash' => [
                'toast' => fn () => $request->session()->get('toast'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
