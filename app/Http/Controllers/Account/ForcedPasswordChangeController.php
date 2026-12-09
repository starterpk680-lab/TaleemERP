<?php

namespace App\Http\Controllers\Account;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** First sign-in with a temporary password: the user must choose their own. */
class ForcedPasswordChangeController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect($request->user()->homeUrl());
        }

        return Inertia::render('auth/change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();

        if (Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Please choose a password different from the temporary one.']);
        }

        $user->forceFill([
            'password' => $request->string('password')->value(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        app(AuditLogger::class)->log('password_changed', $user, 'Temporary password replaced', institutionId: $user->institution_id);
        $this->toast('Password saved. Welcome to TaleemERP!');

        return redirect($user->homeUrl());
    }
}
