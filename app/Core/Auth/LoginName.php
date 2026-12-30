<?php

namespace App\Core\Auth;

use App\Core\Phone\PhoneNumber;
use Illuminate\Support\Str;

/**
 * What a person typed as their login: a mobile number, CNIC/B-Form, email or username, with an
 * optional school code after it ("0001@al-noor").
 *
 * A mobile number, CNIC or email belongs to one person, whatever the school. A username does not:
 * "ahmed" or admission number "0001" can be different people in different schools, so it only means
 * someone together with a school.
 */
final class LoginName
{
    public const PHONE = 'phone';

    public const ID_CARD = 'id_card';

    public const EMAIL = 'email';

    public const USERNAME = 'username';

    private function __construct(public readonly string $value, public readonly string $kind, public readonly ?string $schoolCode) {}

    public static function parse(string $login): self
    {
        $value = trim($login);
        $code = null;
        // The part after the last @ is a school code when it has no dot (an email's always has one).
        if (preg_match('/^(.+)@([a-z0-9-]+)$/i', $value, $m)) {
            $value = trim($m[1]);
            $code = Str::lower($m[2]);
        }
        $kind = match (true) {
            str_contains($value, '@') => self::EMAIL,
            PhoneNumber::normalize($value) !== null => self::PHONE,
            preg_match('/^[\d\s-]+$/', $value) === 1 && strlen(self::digits($value)) === 13 => self::ID_CARD,
            default => self::USERNAME,
        };

        return new self($value, $kind, $code);
    }

    public function phone(): ?string
    {
        return $this->kind === self::PHONE ? PhoneNumber::normalize($this->value) : null;
    }

    public function idCard(): ?string
    {
        return $this->kind === self::ID_CARD ? self::digits($this->value) : null;
    }

    public function isUsername(): bool
    {
        return $this->kind === self::USERNAME;
    }

    /**
     * The name under which wrong tries are counted: the same however a number is typed, and per
     * school for a username, so tries for one school's "ahmed" never slow down another's.
     */
    public function countedAs(?string $schoolCode): string
    {
        $code = $schoolCode ?? $this->schoolCode;

        return match (true) {
            $this->isUsername() => Str::lower($this->value).($code ? '@'.$code : ''),
            default => $this->phone() ?? $this->idCard() ?? Str::lower($this->value),
        };
    }

    private static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }
}
