<?php

namespace App\Core\Tenancy;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Tenant-aware validation rules. Use these for every foreign id coming from a
 * form so a user can never attach a record that belongs to another school.
 */
class TenantRules
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)
            ->where('institution_id', app(TenantContext::class)->require()->getKey());
    }

    public static function unique(string $table, string $column, mixed $ignoreId = null): Unique
    {
        $rule = Rule::unique($table, $column)
            ->where('institution_id', app(TenantContext::class)->require()->getKey());

        return $ignoreId !== null ? $rule->ignore($ignoreId) : $rule;
    }
}
