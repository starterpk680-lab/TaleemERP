<?php

namespace Tests\Unit;

use App\Core\Appearance\AppearanceService;
use PHPUnit\Framework\TestCase;

class AppearanceServiceTest extends TestCase
{
    public function test_defaults_render_css_variables(): void
    {
        $css = AppearanceService::toCss(AppearanceService::normalize([]));

        $this->assertStringContainsString(':root:root{', $css);
        $this->assertStringContainsString('--primary:#0b7a5c;', $css);
        $this->assertStringContainsString(':root.dark{', $css);
    }

    public function test_malicious_values_are_replaced_by_defaults(): void
    {
        $tokens = AppearanceService::normalize([
            'light' => ['primary' => 'red;}</style><script>alert(1)</script>', 'background' => 'url(javascript:x)'],
            'typography' => ['font_body' => "x'; } body{display:none", 'base_size' => 9999],
            'shape' => ['button_style' => 'evil'],
        ]);
        $css = AppearanceService::toCss($tokens);

        $this->assertStringNotContainsString('<', $css);
        $this->assertStringNotContainsString('javascript', $css);
        $this->assertSame('#0b7a5c', $tokens['light']['primary']);
        $this->assertSame('inter', $tokens['typography']['font_body']);
        $this->assertSame(15, $tokens['typography']['base_size']);
        $this->assertSame('solid', $tokens['shape']['button_style']);
    }

    public function test_valid_custom_values_are_kept(): void
    {
        $tokens = AppearanceService::normalize(['light' => ['primary' => '#1D4ED8'], 'typography' => ['base_size' => 16]]);

        $this->assertSame('#1d4ed8', $tokens['light']['primary']);
        $this->assertSame(16, $tokens['typography']['base_size']);
    }

    public function test_readable_text_colour_is_chosen_automatically(): void
    {
        $this->assertSame('#ffffff', AppearanceService::onColor('#0b7a5c'));
        $this->assertSame('#0b1220', AppearanceService::onColor('#fbbf24'));
        $this->assertGreaterThanOrEqual(4.5, AppearanceService::contrast('#ffffff', '#0b7a5c'));
    }
}
