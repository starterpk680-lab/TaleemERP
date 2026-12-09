<?php

namespace App\Core\Phone;

/**
 * Pakistani mobile numbers.
 *
 * Accepts: 03001234567, 0300-1234567, 0300 1234567, +923001234567,
 *          923001234567, 00923001234567, 3001234567 (with spaces/dashes/dots/brackets).
 * Stores:  +923001234567 (E.164)
 * Shows:   0300-1234567
 */
final class PhoneNumber
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '92') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }

        // National significant number for mobiles: 3XXXXXXXXX (10 digits).
        if (! preg_match('/^3\d{9}$/', $digits)) {
            return null;
        }

        return '+92'.$digits;
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    public static function display(?string $e164): ?string
    {
        if ($e164 === null || ! preg_match('/^\+92(3\d{2})(\d{7})$/', $e164, $m)) {
            return $e164;
        }

        return '0'.$m[1].'-'.$m[2];
    }

    /** wa.me format (no plus sign). */
    public static function whatsapp(?string $e164): ?string
    {
        return $e164 ? ltrim($e164, '+') : null;
    }
}
