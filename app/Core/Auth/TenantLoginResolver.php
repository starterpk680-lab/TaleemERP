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

    /**
     * Sign-in without choosing a school (the app): the accounts this login can mean in
     * every active school, at most one per school (a parent account first) and at most
     * $max schools. Platform (super admin) accounts are never included.
     *
     * @return list<User>
     */
    public function findEverywhere(string $login, int $max = 10): array
    {
        $login = trim($login);
        if ($login === '') {
            return [];
        }
        $phone = PhoneNumber::normalize($login);
        $digits = preg_replace('/\D/', '', $login) ?? '';
        $idCard = $phone === null && strlen($digits) === 13 && preg_match('/^[\d\s-]+$/', $login) ? $digits : null;

        $users = User::query()
            ->whereNotNull('institution_id')
            ->whereIn('institution_id', Institution::query()->where('status', Institution::STATUS_ACTIVE)->select('id'))
            ->where(function ($q) use ($login, $phone, $idCard) {
                $q->where('email', strtolower($login))->orWhere('username', $login);
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
                if ($idCard !== null) {
                    $q->orWhere('username', $idCard)
                        ->orWhereIn('id', DB::table('guardians')->where('cnic', $idCard)->whereNotNull('user_id')->select('user_id'))
                        ->orWhereIn('id', DB::table('employees')->where('cnic', $idCard)->whereNotNull('user_id')->select('user_id'))
                        ->orWhereIn('id', DB::table('students')->where('b_form_no', $idCard)->whereNotNull('user_id')->whereNull('deleted_at')->select('user_id'));
                }
            })
            ->orderByRaw("user_type = 'parent' desc")->orderBy('id')
            ->limit($max * 3)->get();

        return $users->unique('institution_id')->take($max)->values()->all();
    }
}
