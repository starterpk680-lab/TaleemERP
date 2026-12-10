<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Platform sign-in at /login (email + password). */
class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticateWith(
            fn (string $login) => User::query()->where('email', strtolower($login))->first(),
        );

        $request->session()->regenerate();

        return redirect()->intended($user->homeUrl());
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $slug = $user?->institution?->slug;

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        $to = $slug ? route('tenant.login', ['institution' => $slug]) : route('login');

        return redirect($to)->with('toast', ['type' => 'success', 'message' => 'You have been signed out.']);
    }
}
