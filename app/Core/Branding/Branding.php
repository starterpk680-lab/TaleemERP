<?php

namespace App\Core\Branding;

use App\Core\Settings\PlatformSettings;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Platform logos and favicon (Super Admin → Appearance → Branding).
 *
 * Files are served from /media/{uuid}; a new upload gets a new uuid, so the
 * URL changes and browsers can never show a stale logo.
 */
class Branding
{
    public const KINDS = ['main' => 'Main logo', 'dark' => 'Logo for dark backgrounds', 'light' => 'Logo for light backgrounds', 'favicon' => 'Favicon'];

    private const CACHE_KEY = 'branding.urls.v1';

    public function __construct(private PlatformSettings $settings) {}

    /** @return array{main: ?string, dark: ?string, light: ?string, favicon: ?string, on_light: ?string, on_dark: ?string, favicon_url: string, favicon_type: string} */
    public function urls(): array
    {
        $files = $this->files();
        $url = fn (string $k) => $files[$k]['url'] ?? null;

        return [
            'main' => $url('main'),
            'dark' => $url('dark'),
            'light' => $url('light'),
            'favicon' => $url('favicon'),
            'on_light' => $url('light') ?? $url('main'),
            'on_dark' => $url('dark') ?? $url('main'),
            'favicon_url' => $url('favicon') ?? '/favicon.svg',
            'favicon_type' => $files['favicon']['mime'] ?? 'image/svg+xml',
        ];
    }

    /** A logo email programs can show (PNG or JPG: Gmail and Outlook do not show SVG), or null. */
    public function emailLogo(): ?string
    {
        foreach (['light', 'main'] as $kind) {
            $f = $this->files()[$kind] ?? null;
            if ($f && in_array($f['mime'], ['image/png', 'image/jpeg'], true)) {
                return $f['url'];
            }
        }

        return null;
    }

    /** @return array<string, array{url: string, mime: string}|null> */
    private function files(): array
    {
        try {
            $files = Cache::remember(self::CACHE_KEY, 3600, function () {
                $out = [];
                foreach (array_keys(self::KINDS) as $kind) {
                    $uuid = $this->settings->get("branding.{$kind}");
                    $file = $uuid ? StoredFile::query()->where('uuid', $uuid)->whereNull('institution_id')->first(['uuid', 'mime']) : null;
                    $out[$kind] = $file ? ['url' => route('media.show', ['uuid' => $file->uuid]), 'mime' => $file->mime] : null;
                }

                return $out;
            });
        } catch (Throwable) {
            $files = array_fill_keys(array_keys(self::KINDS), null);
        }

        return $files;
    }

    public function set(string $kind, ?string $uuid): void
    {
        $this->settings->set("branding.{$kind}", $uuid);
        $this->forget();
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
