<?php

namespace App\Core\Auth;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds the account a person means when signing in, by email, username, mobile number
 * (03… / +92… / 92…) or CNIC/B-Form (13 digits). Shared by the website sign-in and the
 * mobile app API so both accept the exact same input.
 */
class TenantLoginResolver
{
    /** The account in one school. A login with another school's code ("0001@iqra") finds nobody here. */
    public function find(Institution $institution, string $login): ?User
    {
        $name = LoginName::parse($login);
        if ($name->schoolCode !== null && $name->schoolCode !== $institution->slug) {
            return null;
        }

        return User::query()->where('institution_id', $institution->id)
            ->where(fn (Builder $q) => $this->matching($q, $name, $institution->id))
            ->orderByRaw("user_type = 'parent' desc")->first();
    }

    /**
     * Sign-in without choosing a school: the accounts this login can mean in every school with
     * one of these statuses, at most one per school (a parent account first) and at most $max
     * schools. Platform (super admin) accounts are never included.
     *
     * @param  list<string>  $statuses
     * @return list<User>
     */
    public function findEverywhere(string $login, array $statuses = [Institution::STATUS_ACTIVE], int $max = 10): array
    {
        $name = LoginName::parse($login);
        if ($name->value === '') {
            return [];
        }

        $users = User::query()->with('institution')
            ->whereNotNull('institution_id')
            ->whereIn('institution_id', Institution::query()->whereIn('status', $statuses)->when($name->schoolCode, fn ($q, $code) => $q->where('slug', $code))->select('id'))
            ->where(fn (Builder $q) => $this->matching($q, $name))
            ->orderByRaw("user_type = 'parent' desc")->orderBy('id')
            ->limit($max * 3)->get();

        return $users->unique('institution_id')->take($max)->values()->all();
    }

    private function matching(Builder $q, LoginName $name, ?int $institutionId = null): void
    {
        $q->where('email', strtolower($name->value))->orWhere('username', $name->value);
        if ($phone = $name->phone()) {
            $q->orWhere('phone', $phone);
        }
        if ($idCard = $name->idCard()) {
            $people = fn (string $table, string $column) => DB::table($table)
                ->when($institutionId, fn ($w, $id) => $w->where('institution_id', $id))
                ->where($column, $idCard)->whereNotNull('user_id')->select('user_id');
            $q->orWhere('username', $idCard)
                ->orWhereIn('id', $people('guardians', 'cnic'))
                ->orWhereIn('id', $people('employees', 'cnic'))
                ->orWhereIn('id', $people('students', 'b_form_no')->whereNull('deleted_at'));
        }
    }
}
