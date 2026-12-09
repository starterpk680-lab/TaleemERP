<?php

namespace App\Http\Controllers\Auth;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School sign-in at /app/{slug}/login: email, username or mobile number.
 * Lookups are restricted to this institution's users.
 */
class TenantLoginController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function create(): Response|RedirectResponse
    {
        if ($user = auth()->user()) {
            return redirect($user->homeUrl());
        }

        return Inertia::render('auth/tenant-login', [
            'status' => session('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $institution = $this->tenant->require();

        $user = $request->authenticateWith(function (string $login) use ($institution) {
            $query = User::query()->where('institution_id', $institution->id);
            $phone = PhoneNumber::normalize($login);

            return $query->where(function ($q) use ($login, $phone) {
                $q->where('email', strtolower($login))->orWhere('username', $login);
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
            })->first();
        }, 'tenant:'.$institution->id);

        $request->session()->regenerate();

        return redirect()->intended($user->homeUrl());
    }
}
