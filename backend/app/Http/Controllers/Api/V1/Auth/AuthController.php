<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\OtpCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember_me' => ['boolean'],
        ]);

        $user = User::with(['role', 'institution.subscription', 'institution.branches'])
            ->where('email', $validated['identifier'])
            ->orWhere('username', $validated['identifier'])
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            if ($user) {
                LoginHistory::create([
                    'user_id' => $user->id,
                    'institution_id' => $user->institution_id,
                    'ip_address' => $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                    'succeeded' => false,
                    'logged_in_at' => Carbon::now(),
                ]);
            }

            return response()->json([
                'message' => 'Invalid email/username or password.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ], 403);
        }

        LoginHistory::create([
            'user_id' => $user->id,
            'institution_id' => $user->institution_id,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'succeeded' => true,
            'logged_in_at' => Carbon::now(),
        ]);

        $tokenName = !empty($validated['remember_me']) ? 'web-remember' : 'web-session';
        $token = $user->createToken($tokenName)->plainTextToken;

        return response()->json([
            'message' => 'Signed in successfully.',
            'data' => [
                'token' => $token,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'is_super_admin' => $user->is_super_admin,
                    'role' => $user->role?->slug,
                    'institution' => $user->institution,
                ],
            ],
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            $code = (string) random_int(100000, 999999);

            OtpCode::create([
                'email' => $user->email,
                'code' => $code,
                'purpose' => 'password_reset',
                'expires_at' => Carbon::now()->addMinutes(15),
            ]);

            try {
                Mail::raw("Your password reset verification code is: {$code}. It expires in 15 minutes.", function ($msg) use ($user) {
                    $msg->to($user->email)->subject('Password Reset Verification Code');
                });
            } catch (\Throwable) {
                // Keep response uniform even if SMTP is not yet configured in dev
            }
        }

        return response()->json([
            'message' => 'If an account exists for that email, a 6-digit verification code has been sent.',
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);

        $otp = OtpCode::where('email', $validated['email'])
            ->where('code', $validated['code'])
            ->where('purpose', 'password_reset')
            ->whereNull('used_at')
            ->where('expires_at', '>', Carbon::now())
            ->latest()
            ->first();

        if (!$otp) {
            return response()->json([
                'message' => 'Invalid or expired 6-digit verification code.',
            ], 422);
        }

        return response()->json([
            'message' => 'Verification code confirmed.',
            'verified' => true,
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $otp = OtpCode::where('email', $validated['email'])
            ->where('code', $validated['code'])
            ->where('purpose', 'password_reset')
            ->whereNull('used_at')
            ->where('expires_at', '>', Carbon::now())
            ->latest()
            ->first();

        if (!$otp) {
            return response()->json([
                'message' => 'Invalid or expired 6-digit verification code.',
            ], 422);
        }

        $user = User::where('email', $validated['email'])->firstOrFail();
        $user->update(['password' => $validated['password']]);
        $otp->update(['used_at' => Carbon::now()]);
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Your password has been reset successfully. You can now sign in.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['role', 'institution.subscription', 'institution.branches']);

        return response()->json([
            'data' => $user,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
