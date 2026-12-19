<?php

namespace App\Rules;

use App\Core\Phone\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PakistaniMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PhoneNumber::isValid($value)) {
            $fail('Enter a valid Pakistani mobile number, e.g. 0300-1234567 or +92 300 1234567.');
        }
    }
}
