<?php

namespace App\Http\Controllers\Auth;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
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

        $user = $request->authenticateWith(function (string $login) use ($institution) {
            $query = User::query()->where('institution_id', $institution->id);
            $phone = PhoneNumber::normalize($login);
            // CNIC (parents, staff) or B-form (students): 13 digits, with or without dashes.
            $digits = preg_replace('/\D/', '', $login) ?? '';
            $idCard = $phone === null && strlen($digits) === 13 && preg_match('/^[\d\s-]+$/', $login) ? $digits : null;

            return $query->where(function ($q) use ($login, $phone, $idCard, $institution) {
                $q->where('email', strtolower($login))->orWhere('username', $login);
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
                if ($idCard !== null) {
                    $q->orWhere('username', $idCard)
                        ->orWhereIn('id', DB::table('guardians')->where('institution_id', $institution->id)->where('cnic', $idCard)->whereNotNull('user_id')->select('user_id'))
                        ->orWhereIn('id', DB::table('employees')->where('institution_id', $institution->id)->where('cnic', $idCard)->whereNotNull('user_id')->select('user_id'))
                        ->orWhereIn('id', DB::table('students')->where('institution_id', $institution->id)->where('b_form_no', $idCard)->whereNotNull('user_id')->whereNull('deleted_at')->select('user_id'));
                }
            })->orderByRaw("user_type = 'parent' desc")->first();
        }, 'tenant:'.$institution->id);

        $request->session()->regenerate();

        return redirect()->intended($user->homeUrl());
    }
}
