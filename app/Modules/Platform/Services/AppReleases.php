<?php

namespace App\Modules\Platform\Services;

/**
 * The Android apps are downloaded from this website (not Play Store). Each
 * release is two files uploaded to public_html/downloads/:
 *   taleemerp.apk + taleemerp.json      (main app)
 *   taleem-sms.apk + taleem-sms.json    (school SMS phone app)
 * The .json is made by the app build (version, size, SHA-256) and is what the
 * apps check to update themselves. Nothing here is invented: no file, no button.
 */
class AppReleases
{
    public const APPS = [
        'main' => ['file' => 'taleemerp', 'name' => 'TaleemERP', 'for' => 'Parents, students, teachers and school staff'],
        'sms' => ['file' => 'taleem-sms', 'name' => 'TaleemERP SMS', 'for' => 'The school’s own Android phone that sends SMS from its SIM'],
    ];

    /** @return array<string, mixed>|null */
    public function latest(string $app): ?array
    {
        $def = self::APPS[$app] ?? null;
        if (! $def) {
            return null;
        }
        $dir = public_path('downloads');
        $meta = @json_decode((string) @file_get_contents("{$dir}/{$def['file']}.json"), true);
        $apk = "{$dir}/{$def['file']}.apk";
        if (! is_array($meta) || ! is_file($apk) || ! isset($meta['version_code'])) {
            return null;
        }

        return [
            'app' => $app,
            'name' => $def['name'],
            'for' => $def['for'],
            'version_code' => (int) $meta['version_code'],
            'version_name' => (string) ($meta['version_name'] ?? $meta['version_code']),
            'size' => filesize($apk) ?: (int) ($meta['size'] ?? 0),
            'sha256' => (string) ($meta['sha256'] ?? ''),
            'min_android' => (string) ($meta['min_android'] ?? ''),
            'notes' => self::forPeople((string) ($meta['notes'] ?? '')),
            'released_at' => $meta['released_at'] ?? date(DATE_ATOM, (int) filemtime($apk)),
            // The version in the link gives every release a new address, so Hostinger's CDN never serves an old file.
            'url' => url("/downloads/{$def['file']}.apk").'?v='.(int) $meta['version_code'],
        ];
    }

    /** "What's new" without lines that come from GitHub: they say nothing to a parent or a school. */
    private static function forPeople(string $notes): string
    {
        $lines = array_filter(preg_split('/\R/u', $notes) ?: [], fn (string $l) => ! preg_match('/^\s*Merge (pull request #|(remote-tracking )?branch )|github\.com/i', $l));

        return trim(implode("\n", $lines));
    }
}
