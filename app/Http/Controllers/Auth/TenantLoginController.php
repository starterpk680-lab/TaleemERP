<?php

namespace App\Http\Controllers\Auth;

use App\Core\Auth\TenantLoginResolver;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School sign-in at /app/{slug}/login: email, username, mobile number (03…, +92…, 92…)
 * or CNIC / B-form number (with or without dashes) of a parent, staff member or student.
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

        $user = $request->authenticateWith(
            fn (string $login) => app(TenantLoginResolver::class)->find($institution, $login),
            'tenant:'.$institution->id,
        );

        $request->session()->regenerate();

        return redirect()->intended($user->homeUrl());
    }
}
