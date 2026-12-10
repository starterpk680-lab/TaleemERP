<?php

namespace App\Core\Auth;

use App\Core\Phone\PhoneNumber;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Finds the account a person means when signing in to a school, by email,
 * username, mobile number (03… / +92… / 92…) or CNIC/B-Form (13 digits).
 * Shared by the website sign-in and the mobile app API so both accept the
 * exact same input.
 */
class TenantLoginResolver
{
    public function find(Institution $institution, string $login): ?User
    {
        $login = trim($login);
        $query = User::query()->where('institution_id', $institution->id);
        $phone = PhoneNumber::normalize($login);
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
    }
}
