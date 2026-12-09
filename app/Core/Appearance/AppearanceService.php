<?php

namespace App\Core\Appearance;

use App\Core\Settings\PlatformSettings;
use App\Models\AppearanceSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Design tokens controlled by Super Admin (Appearance & Design Settings).
 *
 * Tokens are stored as JSON, strictly validated against the schema below
 * (hex colours, bounded numbers, enum values only — no free CSS, so nothing
 * can be injected), and rendered into CSS custom properties in <head>.
 * Every component reads these variables, so a change applies app-wide.
 */
class AppearanceService
{
    private const CACHE_KEY = 'appearance.active.v1';

    /** Bundled font choices: key => CSS font stack. */
    public const FONTS = [
        'inter' => "'Inter Variable', 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif",
        'jakarta' => "'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif",
        'poppins' => "'Poppins', ui-sans-serif, system-ui, sans-serif",
        'nunito' => "'Nunito Variable', 'Nunito', ui-sans-serif, system-ui, sans-serif",
        'dm-sans' => "'DM Sans Variable', 'DM Sans', ui-sans-serif, system-ui, sans-serif",
        'manrope' => "'Manrope Variable', 'Manrope', ui-sans-serif, system-ui, sans-serif",
        'roboto' => "'Roboto Variable', 'Roboto', ui-sans-serif, system-ui, sans-serif",
        'source-serif' => "'Source Serif 4 Variable', 'Source Serif 4', ui-serif, Georgia, serif",
        'system' => "ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
        'serif' => "ui-serif, Georgia, Cambria, 'Times New Roman', serif",
    ];

    public const FONT_LABELS = [
        'inter' => 'Inter', 'jakarta' => 'Plus Jakarta Sans', 'poppins' => 'Poppins', 'nunito' => 'Nunito', 'dm-sans' => 'DM Sans',
        'manrope' => 'Manrope', 'roboto' => 'Roboto', 'source-serif' => 'Source Serif', 'system' => 'Device default (system UI)', 'serif' => 'Classic serif (Georgia)',
    ];

    /** Settings key holding uploaded fonts: list of {key, name, uuid}. */
    public const CUSTOM_FONTS_KEY = 'appearance.custom_fonts';

    /** @var array<string, array{name: string, uuid: string}>|null */
    private static ?array $customFonts = null;

    /** @return array<string, array{name: string, uuid: string}> key => font */
    public static function customFonts(): array
    {
        if (self::$customFonts !== null) {
            return self::$customFonts;
        }

        try {
            $list = app(PlatformSettings::class)->get(self::CUSTOM_FONTS_KEY) ?? [];
        } catch (Throwable) {
            $list = [];
        }
        $out = [];
        foreach (is_array($list) ? $list : [] as $f) {
            if (isset($f['key'], $f['name'], $f['uuid']) && preg_match('/^custom-[a-z0-9]{1,30}$/', $f['key']) && preg_match('/^[0-9a-z]{26}$/', (string) $f['uuid'])) {
                $out[$f['key']] = ['name' => (string) $f['name'], 'uuid' => (string) $f['uuid']];
            }
        }

        return self::$customFonts = $out;
    }

    public static function forgetCustomFonts(): void
    {
        self::$customFonts = null;
    }

    /** CSS stack for any font key (bundled or uploaded). */
    public static function fontStack(string $key): string
    {
        if (isset(self::FONTS[$key])) {
            return self::FONTS[$key];
        }
        $custom = self::customFonts()[$key] ?? null;

        return $custom ? "'".self::fontFamily($key)."', ui-sans-serif, system-ui, sans-serif" : self::FONTS['inter'];
    }

    /** Internal family name for an uploaded font (never user text, so it can't break CSS). */
    private static function fontFamily(string $key): string
    {
        return 'TaleemCustom-'.substr($key, 7);
    }

    private const COLOR_KEYS = [
        'primary', 'secondary', 'accent', 'background', 'foreground', 'card', 'muted', 'muted_foreground',
        'border', 'sidebar', 'sidebar_foreground', 'header', 'success', 'warning', 'danger', 'info',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'typography' => [
                'font_body' => 'inter',
                'font_heading' => 'jakarta',
                'font_dashboard' => 'inter',
                'base_size' => 15,       // px
                'small_size' => 13,      // px
                'table_size' => 14,      // px
                'button_size' => 14,     // px
                'heading_scale' => 1.2,  // ratio between heading levels
                'weight_body' => 400,
                'weight_heading' => 650,
                'line_height' => 1.55,
                'letter_spacing' => 0,   // em × 100 (e.g. -1 = -0.01em)
            ],
            'light' => [
                'primary' => '#0b7a5c',
                'secondary' => '#4f46e5',
                'accent' => '#f59e0b',
                'background' => '#f6f8fa',
                'foreground' => '#0f172a',
                'card' => '#ffffff',
                'muted' => '#eef2f6',
                'muted_foreground' => '#5b6b80',
                'border' => '#e3e8ef',
                'sidebar' => '#0b1324',
                'sidebar_foreground' => '#c9d3e1',
                'header' => '#ffffff',
                'success' => '#15803d',
                'warning' => '#d97706',
                'danger' => '#dc2626',
                'info' => '#0284c7',
            ],
            'dark' => [
                'primary' => '#22c58b',
                'secondary' => '#818cf8',
                'accent' => '#fbbf24',
                'background' => '#0a101d',
                'foreground' => '#e5eaf2',
                'card' => '#111a2b',
                'muted' => '#18233a',
                'muted_foreground' => '#93a1b6',
                'border' => '#1f2b44',
                'sidebar' => '#070c17',
                'sidebar_foreground' => '#b4c0d3',
                'header' => '#0d1526',
                'success' => '#22c55e',
                'warning' => '#f59e0b',
                'danger' => '#f05252',
                'info' => '#38bdf8',
            ],
            'shape' => [
                'radius' => 0.75,            // rem
                'button_style' => 'solid',   // solid | soft | outline
                'card_style' => 'elevated',  // elevated | bordered | flat
                'input_style' => 'outline',  // outline | filled
            ],
            'theme' => [
                'default' => 'system',       // light | dark | system
                'allow_toggle' => true,
            ],
        ];
    }

    /** Active, validated tokens. @return array<string, mixed> */
    public function tokens(): array
    {
        try {
            $stored = Cache::remember(self::CACHE_KEY, 3600, function () {
                $row = AppearanceSetting::query()->where('is_active', true)->latest('version')->first();

                return ['version' => $row?->version ?? 0, 'tokens' => $row?->tokens ?? []];
            });
        } catch (Throwable) {
            $stored = ['version' => 0, 'tokens' => []];
        }

        return self::normalize($stored['tokens']) + ['_version' => $stored['version']];
    }

    /** Versions, newest first. @return \Illuminate\Support\Collection<int, AppearanceSetting> */
    public function history(int $limit = 20): Collection
    {
        return AppearanceSetting::query()->latest('version')->limit($limit)->get();
    }

    /** Save a new version and make it active. @param array<string, mixed> $tokens */
    public function save(array $tokens, ?int $userId): AppearanceSetting
    {
        $next = (int) AppearanceSetting::query()->max('version') + 1;
        AppearanceSetting::query()->where('is_active', true)->update(['is_active' => false]);

        $row = AppearanceSetting::query()->create([
            'version' => $next,
            'tokens' => self::normalize($tokens),
            'is_active' => true,
            'created_by' => $userId,
        ]);

        Cache::forget(self::CACHE_KEY);

        return $row;
    }

    /**
     * Coerce arbitrary input into a safe token set; anything invalid falls
     * back to the default value.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $d = self::defaults();
        $t = $input['typography'] ?? [];
        $num = fn ($v, float $min, float $max, $fallback) => is_numeric($v) && $v >= $min && $v <= $max ? $v + 0 : $fallback;
        $font = fn ($v, string $fallback) => is_string($v) && (array_key_exists($v, self::FONTS) || array_key_exists($v, self::customFonts())) ? $v : $fallback;
        $enum = fn ($v, array $allowed, string $fallback) => in_array($v, $allowed, true) ? $v : $fallback;

        $out = [
            'typography' => [
                'font_body' => $font($t['font_body'] ?? null, $d['typography']['font_body']),
                'font_heading' => $font($t['font_heading'] ?? null, $d['typography']['font_heading']),
                'font_dashboard' => $font($t['font_dashboard'] ?? null, $d['typography']['font_dashboard']),
                'base_size' => $num($t['base_size'] ?? null, 12, 20, $d['typography']['base_size']),
                'small_size' => $num($t['small_size'] ?? null, 10, 16, $d['typography']['small_size']),
                'table_size' => $num($t['table_size'] ?? null, 11, 18, $d['typography']['table_size']),
                'button_size' => $num($t['button_size'] ?? null, 11, 18, $d['typography']['button_size']),
                'heading_scale' => $num($t['heading_scale'] ?? null, 1.05, 1.5, $d['typography']['heading_scale']),
                'weight_body' => $num($t['weight_body'] ?? null, 300, 600, $d['typography']['weight_body']),
                'weight_heading' => $num($t['weight_heading'] ?? null, 400, 800, $d['typography']['weight_heading']),
                'line_height' => $num($t['line_height'] ?? null, 1.2, 2.0, $d['typography']['line_height']),
                'letter_spacing' => $num($t['letter_spacing'] ?? null, -5, 10, $d['typography']['letter_spacing']),
            ],
        ];

        foreach (['light', 'dark'] as $mode) {
            foreach (self::COLOR_KEYS as $key) {
                $value = $input[$mode][$key] ?? null;
                $out[$mode][$key] = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $d[$mode][$key];
            }
        }

        $s = $input['shape'] ?? [];
        $out['shape'] = [
            'radius' => $num($s['radius'] ?? null, 0, 1.5, $d['shape']['radius']),
            'button_style' => $enum($s['button_style'] ?? null, ['solid', 'soft', 'outline'], $d['shape']['button_style']),
            'card_style' => $enum($s['card_style'] ?? null, ['elevated', 'bordered', 'flat'], $d['shape']['card_style']),
            'input_style' => $enum($s['input_style'] ?? null, ['outline', 'filled'], $d['shape']['input_style']),
        ];

        $th = $input['theme'] ?? [];
        $out['theme'] = [
            'default' => $enum($th['default'] ?? null, ['light', 'dark', 'system'], $d['theme']['default']),
            'allow_toggle' => isset($th['allow_toggle']) ? (bool) $th['allow_toggle'] : $d['theme']['allow_toggle'],
        ];

        return $out;
    }

    /** CSS custom properties for the given tokens. @param array<string, mixed> $tokens */
    public static function toCss(array $tokens): string
    {
        $t = $tokens['typography'];
        $s = $tokens['shape'];

        $root = [
            '--font-body' => self::fontStack($t['font_body']),
            '--font-heading' => self::fontStack($t['font_heading']),
            '--font-dashboard' => self::fontStack($t['font_dashboard']),
            '--text-base-size' => ($t['base_size'] / 16).'rem',
            '--text-small-size' => ($t['small_size'] / 16).'rem',
            '--text-table-size' => ($t['table_size'] / 16).'rem',
            '--text-button-size' => ($t['button_size'] / 16).'rem',
            '--heading-scale' => (string) $t['heading_scale'],
            '--font-weight-body' => (string) $t['weight_body'],
            '--font-weight-heading' => (string) $t['weight_heading'],
            '--line-height-body' => (string) $t['line_height'],
            '--letter-spacing-body' => ($t['letter_spacing'] / 100).'em',
            '--radius' => $s['radius'].'rem',
        ];

        $css = '';
        foreach (array_unique([$t['font_body'], $t['font_heading'], $t['font_dashboard']]) as $key) {
            if (isset(self::customFonts()[$key])) {
                $url = route('media.show', ['uuid' => self::customFonts()[$key]['uuid']]);
                $css .= "@font-face{font-family:'".self::fontFamily($key)."';src:url('{$url}') format('woff2');font-weight:100 900;font-display:swap}";
            }
        }

        // Doubled selectors outrank the defaults in app.css, wherever the stylesheet loads.
        $css .= ':root:root{'.self::declarations($root).self::declarations(self::colorVars($tokens['light'])).'}';
        $css .= ':root.dark{'.self::declarations(self::colorVars($tokens['dark'])).'}';

        return $css;
    }

    /** Short hash so caches bust whenever tokens change. */
    public static function hash(array $tokens): string
    {
        return substr(md5((string) json_encode($tokens)), 0, 10);
    }

    /**
     * @param  array<string, string>  $c
     * @return array<string, string>
     */
    private static function colorVars(array $c): array
    {
        return [
            '--background' => $c['background'],
            '--foreground' => $c['foreground'],
            '--card' => $c['card'],
            '--card-foreground' => $c['foreground'],
            '--popover' => $c['card'],
            '--popover-foreground' => $c['foreground'],
            '--primary' => $c['primary'],
            '--primary-foreground' => self::onColor($c['primary']),
            '--secondary' => $c['secondary'],
            '--secondary-foreground' => self::onColor($c['secondary']),
            '--accent' => $c['accent'],
            '--accent-foreground' => self::onColor($c['accent']),
            '--muted' => $c['muted'],
            '--muted-foreground' => $c['muted_foreground'],
            '--border' => $c['border'],
            '--input' => $c['border'],
            '--ring' => $c['primary'],
            '--header' => $c['header'],
            '--header-foreground' => self::onColor($c['header'], $c['foreground']),
            '--sidebar' => $c['sidebar'],
            '--sidebar-foreground' => $c['sidebar_foreground'],
            '--sidebar-primary' => $c['primary'],
            '--sidebar-primary-foreground' => self::onColor($c['primary']),
            '--sidebar-accent' => self::isDark($c['sidebar']) ? self::mix($c['sidebar'], '#ffffff', 0.08) : self::mix($c['sidebar'], '#000000', 0.05),
            '--sidebar-accent-foreground' => self::isDark($c['sidebar']) ? '#ffffff' : $c['foreground'],
            '--sidebar-border' => self::isDark($c['sidebar']) ? self::mix($c['sidebar'], '#ffffff', 0.08) : $c['border'],
            '--sidebar-ring' => $c['primary'],
            '--success' => $c['success'],
            '--success-foreground' => self::onColor($c['success']),
            '--warning' => $c['warning'],
            '--warning-foreground' => self::onColor($c['warning']),
            '--destructive' => $c['danger'],
            '--destructive-foreground' => self::onColor($c['danger']),
            '--info' => $c['info'],
            '--info-foreground' => self::onColor($c['info']),
            '--chart-1' => $c['primary'],
            '--chart-2' => $c['secondary'],
            '--chart-3' => $c['accent'],
            '--chart-4' => $c['info'],
            '--chart-5' => $c['danger'],
        ];
    }

    /** @param array<string, string> $vars */
    private static function declarations(array $vars): string
    {
        $out = '';
        foreach ($vars as $name => $value) {
            $out .= $name.':'.$value.';';
        }

        return $out;
    }

    /** Readable text colour (white or near-black) on a background. */
    public static function onColor(string $hex, ?string $darkText = null): string
    {
        return self::luminance($hex) > 0.42 ? ($darkText ?? '#0b1220') : '#ffffff';
    }

    public static function isDark(string $hex): bool
    {
        return self::luminance($hex) < 0.35;
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);
        $lin = fn (int $c) => ($c / 255) <= 0.03928 ? ($c / 255) / 12.92 : ((($c / 255) + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }

    /** WCAG contrast ratio between two colours. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a) + 0.05;
        $lb = self::luminance($b) + 0.05;

        return round(max($la, $lb) / min($la, $lb), 2);
    }

    private static function mix(string $a, string $b, float $weight): string
    {
        [$r1, $g1, $b1] = self::rgb($a);
        [$r2, $g2, $b2] = self::rgb($b);
        $m = fn ($x, $y) => (int) round($x * (1 - $weight) + $y * $weight);

        return sprintf('#%02x%02x%02x', $m($r1, $r2), $m($g1, $g2), $m($b1, $b2));
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
