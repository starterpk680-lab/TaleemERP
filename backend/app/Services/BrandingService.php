<?php

namespace App\Services;

use App\Models\PlatformBranding;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class BrandingService
{
    public const CACHE_KEY = 'platform_branding_current';

    public function getCurrent(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $branding = PlatformBranding::query()->first();

            if (!$branding) {
                return [
                    'platform_name' => config('app.name', 'TaleemERP'),
                    'tagline' => 'Complete School & Academy Management ERP',
                    'logo_url' => null,
                    'logo_version' => 1,
                    'favicon_url' => null,
                    'favicon_version' => 1,
                    'primary_color' => '#2563EB',
                    'secondary_color' => '#6D28D9',
                    'appearance_settings' => self::defaultAppearance(),
                ];
            }

            return [
                'platform_name' => $branding->platform_name,
                'tagline' => $branding->tagline,
                'logo_url' => $branding->logo_path
                    ? Storage::disk('public')->url($branding->logo_path).'?v='.$branding->logo_version
                    : null,
                'logo_version' => $branding->logo_version,
                'favicon_url' => $branding->favicon_path
                    ? Storage::disk('public')->url($branding->favicon_path).'?v='.$branding->favicon_version
                    : null,
                'favicon_version' => $branding->favicon_version,
                'primary_color' => $branding->primary_color,
                'secondary_color' => $branding->secondary_color,
                'appearance_settings' => $branding->appearance_settings ?: self::defaultAppearance(),
            ];
        });
    }

    public static function defaultAppearance(): array
    {
        return [
            'body_font' => 'Inter',
            'heading_font' => 'Inter',
            'base_font_size' => 14,
            'heading_weight' => 700,
            'line_height' => 1.5,
        ];
    }

    public function updateBranding(array $data): array
    {
        $branding = PlatformBranding::query()->firstOrCreate([], [
            'platform_name' => config('app.name', 'TaleemERP'),
        ]);

        if (!empty($data['logo_path']) && $data['logo_path'] !== $branding->logo_path) {
            $branding->logo_version = ($branding->logo_version ?? 1) + 1;
        }

        if (!empty($data['favicon_path']) && $data['favicon_path'] !== $branding->favicon_path) {
            $branding->favicon_version = ($branding->favicon_version ?? 1) + 1;
        }

        $branding->fill($data);
        $branding->save();

        Cache::forget(self::CACHE_KEY);

        return $this->getCurrent();
    }
}
