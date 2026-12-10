<?php

namespace App\Http\Middleware;

use App\Core\Appearance\AppearanceService;
use App\Core\Branding\Branding;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Models\Communication\UserNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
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
        // Encrypt signed-in pages kept in browser history, so "Back" after
        // sign-out cannot show them (the key is cleared on logout). Needs a
        // secure context (https or localhost).
        if ($request->user() && ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://') || in_array($request->getHost(), ['localhost', '127.0.0.1'], true))) {
            Inertia::encryptHistory();
        }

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
                    'role_label' => $this->roleLabel($user),
                ] : null,
                // Convenience for the UI only; the server re-checks every action.
                'can' => fn () => $user ? array_keys($user->effectivePermissions()) : [],
                'impersonating' => (bool) $request->session()->get('impersonator_id'),
            ],
            'theme' => fn () => (function () {
                $tokens = app(AppearanceService::class)->tokens();

                return ['allow_toggle' => $tokens['theme']['allow_toggle'], 'default' => $tokens['theme']['default']];
            })(),
            'branding' => fn () => (function () use ($request, $user) {
                $urls = app(Branding::class)->urls();
                $tokens = app(AppearanceService::class)->tokens();
                $institution = $user?->institution_id ? app(TenantContext::class)->get() : null;

                return [
                    'on_light' => $urls['on_light'],
                    'on_dark' => $urls['on_dark'],
                    // The sidebar background decides which platform logo is readable on it.
                    'sidebar_dark' => AppearanceService::isDark($tokens['light']['sidebar']),
                    'institution_logo' => $institution?->logoUrl(),
                    'preview' => $request->hasSession() && $request->session()->has('appearance.preview'),
                ];
            })(),
            'flash' => [
                'toast' => fn () => $request->session()->get('toast'),
                // One-time display of a new or reset password (never stored in plain text).
                'credentials' => fn () => $request->session()->get('credentials'),
            ],
            // Bell badge (in-app notifications for this school's users).
            'notifications' => fn () => $user && $user->institution_id && app(TenantContext::class)->get()
                ? ['unread' => UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count()]
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** What the profile corner shows under the name: Owner, the user's roles, or the account type. */
    private function roleLabel(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return 'Super Admin';
        }
        if ($user->is_owner) {
            return 'Owner / Admin';
        }
        if (in_array($user->user_type, [User::TYPE_STUDENT, User::TYPE_PARENT], true)) {
            return $user->user_type === User::TYPE_PARENT ? 'Parent' : 'Student';
        }
        $roles = $user->roles()->where('roles.institution_id', $user->institution_id)->orderBy('roles.id')->pluck('roles.name');

        return match (true) {
            $roles->isEmpty() => 'Staff (no role yet)',
            $roles->count() <= 2 => $roles->implode(' · '),
            default => $roles->take(2)->implode(' · ').' +'.($roles->count() - 2),
        };
    }
}
