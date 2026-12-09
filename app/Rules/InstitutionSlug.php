<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class InstitutionSlug implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/', $value) || str_contains($value, '--')) {
            $fail('Use 3–60 lowercase letters, numbers and single hyphens (e.g. al-noor-school).');

            return;
        }

        if (in_array($value, config('taleem.reserved_slugs', []), true)) {
            $fail('This address is reserved. Please choose another.');
        }
    }
}
