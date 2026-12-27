<?php

namespace App\Core\Auth;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Suggests a username for a teacher or staff member from the name: "Ahmed Khan" → ahmed.khan, or
 * ahmed.khan2 when this school already has one. With the school's code it looks like an email
 * (ahmed.khan@al-noor) and is different from every other school's; no emails can be sent to it.
 */
class StaffUsername
{
    private const TITLES = ['mr', 'mrs', 'ms', 'miss', 'dr', 'prof', 'sir', 'madam', 'engr'];

    public function suggest(Institution $school, string $name): string
    {
        $words = preg_split('/[^a-z]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_diff($words, self::TITLES));
        $base = match (count($words)) {
            0 => 'staff',
            1 => $words[0],
            default => $words[0].'.'.end($words),
        };
        $base = Str::limit(strlen($base) < 3 ? $base.'.staff' : $base, 50, '');

        for ($n = 1; ; $n++) {
            $username = $n === 1 ? $base : $base.$n;
            // Deleted accounts still hold their username.
            if (! User::withTrashed()->where('institution_id', $school->id)->where('username', $username)->exists()) {
                return $username;
            }
        }
    }
}
