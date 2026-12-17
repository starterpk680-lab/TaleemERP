<?php

namespace App\Core\Auth;

use App\Models\Institution;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * A school's default password (Users → Default password): given to every new login and every
 * password reset, and the person must change it when they first sign in.
 *
 * Kept encrypted (APP_KEY) in institutions.settings.secrets — outside the normal settings
 * groups, so it is never sent to the Settings page — and shown only to people who may reset
 * passwords. Without one, a random password is made as before.
 */
class DefaultPassword
{
    public const MIN = 8;

    public function get(Institution $institution): ?string
    {
        $blob = $institution->settings['secrets']['default_password'] ?? null;
        if (! is_string($blob) || $blob === '') {
            return null;
        }
        try {
            return Crypt::decryptString($blob);
        } catch (Throwable) {
            return null; // encrypted with another APP_KEY
        }
    }

    public function set(Institution $institution, ?string $password): void
    {
        $settings = $institution->settings ?? [];
        if ($password === null || $password === '') {
            unset($settings['secrets']['default_password']);
        } else {
            $settings['secrets']['default_password'] = Crypt::encryptString($password);
        }
        if (($settings['secrets'] ?? null) === []) {
            unset($settings['secrets']);
        }
        // Quietly: the automatic change log would copy the encrypted value; the controller logs the change without it.
        $institution->forceFill(['settings' => $settings])->saveQuietly();
    }

    /**
     * The password for a new login or a reset: the one typed, else the school default, else random.
     *
     * @return array{password: string, default: bool}
     */
    public function pick(Institution $institution, ?string $typed, int $randomLength = 8): array
    {
        if ($typed !== null && $typed !== '') {
            return ['password' => $typed, 'default' => false];
        }
        $default = $this->get($institution);

        return $default !== null
            ? ['password' => $default, 'default' => true]
            : ['password' => Str::password($randomLength, symbols: false), 'default' => false];
    }
}
