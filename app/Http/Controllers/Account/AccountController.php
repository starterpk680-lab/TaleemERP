<?php

namespace App\Http\Controllers\Account;

use App\Core\Audit\AuditLogger;
use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** "My account" for every signed-in user: profile, password, other sessions. */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('account/settings', [
            // Lets the shared /account page show the right school's navigation.
            'account_context' => $user->institution ? ['slug' => $user->institution->slug, 'name' => $user->institution->name] : null,
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'phone' => PhoneNumber::display($user->phone),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'password_changed_at' => $user->password_changed_at?->toIso8601String(),
            ],
            // Phones signed in to the TaleemERP app.
            // Homework reminders (school users only).
            'preferences' => $user->institution_id ? $user->preferenceValues() : null,
            'devices' => $user->institution_id ? $user->tokens()->latest('last_used_at')->get()->map(fn ($t) => DeviceController::row($t))->values() : [],
        ]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        abort_unless($request->user()->institution_id, 404);
        $data = $request->validate(collect(User::PREFERENCES)->mapWithKeys(fn ($k) => [$k => ['sometimes', 'boolean']])->all());
        $request->user()->savePreferences($data);
        $this->toast('Saved.');

        return back();
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                $user->isPortalUser() ? 'nullable' : 'required', 'email', 'max:150',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
        ]);

        $emailChanged = strtolower((string) ($data['email'] ?? '')) !== strtolower((string) $user->email);

        $user->fill([
            'name' => $data['name'],
            'email' => isset($data['email']) ? strtolower($data['email']) : null,
            'phone' => PhoneNumber::normalize($data['phone'] ?? null),
        ]);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();
        $this->toast('Profile updated.');

        return back();
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        abort_if($request->session()->has('impersonator_id'), 403, 'Passwords cannot be changed while viewing as another user.');

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $request->string('password')->value(),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ])->save();

        app(AuditLogger::class)->log('password_changed', $user, 'Password changed', institutionId: $user->institution_id);
        $this->toast('Password changed.');

        return back();
    }

    public function destroyDevice(Request $request, int $device): RedirectResponse
    {
        abort_if($request->session()->has('impersonator_id'), 403);
        $user = $request->user();
        $token = $user->tokens()->whereKey($device)->first();
        abort_if($token === null, 404);
        $token->delete();
        app(AuditLogger::class)->log('app_device_signed_out', $user, 'Signed out the app on '.$token->name, institutionId: $user->institution_id);
        $this->toast('That phone has been signed out of the app.');

        return back();
    }

    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        abort_if($request->session()->has('impersonator_id'), 403);

        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
        }

        Auth::logoutOtherDevices((string) $request->input('password'));
        app(AuditLogger::class)->log('logout_other_devices', $request->user(), 'Signed out other devices', institutionId: $request->user()->institution_id);
        $this->toast('All other devices have been signed out.');

        return back();
    }
}
