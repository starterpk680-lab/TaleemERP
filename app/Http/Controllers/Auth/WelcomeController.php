<?php

namespace App\Http\Controllers\Auth;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\AccountLock;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** First-time password for newly approved institution owners (7-day link). */
class WelcomeController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        return Inertia::render('auth/welcome', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $signedIn = null;
        $status = Password::broker('invites')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request, &$signedIn) {
                $user->forceFill([
                    'password' => $request->string('password')->value(),
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                    'password_changed_at' => now(),
                    'email_verified_at' => $user->email_verified_at ?? now(), // the link proves the email
                ])->save();
                AccountLock::unlock($user);
                $signedIn = $user;
            },
        );

        if ($status !== Password::PASSWORD_RESET || ! $signedIn) {
            throw ValidationException::withMessages(['email' => 'This welcome link is invalid or has expired. Ask TaleemERP support for a new one.']);
        }

        app(AuditLogger::class)->log('welcome_password_set', $signedIn, 'Owner set first password', institutionId: $signedIn->institution_id, userId: $signedIn->id);
        Auth::login($signedIn);
        $request->session()->regenerate();

        return redirect($signedIn->homeUrl())->with('toast', ['type' => 'success', 'message' => 'Welcome to TaleemERP! Your account is ready.']);
    }
}
