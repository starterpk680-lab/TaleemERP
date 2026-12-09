<?php

namespace App\Core\Settings;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Key/value platform settings, cached for one hour. */
class PlatformSettings
{
    private const CACHE_KEY = 'platform_settings.all';

    /** Defaults used when a key has never been saved. */
    private const DEFAULTS = [
        'auth.require_email_verification' => false,
        'auth.session_idle_minutes' => 120,
    ];

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : (self::DEFAULTS[$key] ?? $default);
    }

    public function set(string $key, mixed $value): void
    {
        PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 3600, fn () => PlatformSetting::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            return []; // database not migrated yet
        }
    }
}
