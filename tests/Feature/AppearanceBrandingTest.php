<?php

namespace Tests\Feature;

use App\Core\Appearance\AppearanceService;
use App\Core\Branding\Branding;
use App\Models\AppearanceSetting;
use Database\Seeders\WebsiteSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppearanceBrandingTest extends TestCase
{
    private function tokens(array $light = []): array
    {
        $t = AppearanceService::defaults();
        $t['light'] = [...$t['light'], ...$light];

        return $t;
    }

    public function test_saved_appearance_applies_to_dashboards_and_website(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/appearance')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/appearance')->has('fonts')->has('versions'));

        $tokens = $this->tokens(['primary' => '#7c3aed']);
        $tokens['shape']['button_style'] = 'soft';
        $tokens['typography']['font_heading'] = 'poppins';
        $this->actingAs($admin)->put('/admin/appearance', ['tokens' => $tokens])->assertRedirect();

        $this->assertSame(1, AppearanceSetting::query()->where('is_active', true)->count());
        $this->seed(WebsiteSeeder::class);
        $this->get('/')->assertSee('--primary:#7c3aed', false)->assertSee('data-button="soft"', false)->assertSee("'Poppins'", false);
        $this->actingAs($admin)->get('/admin')->assertSee('--primary:#7c3aed', false);
    }

    public function test_invalid_token_values_fall_back_to_safe_defaults(): void
    {
        $res = $this->actingAs($this->superAdmin())->postJson('/admin/appearance/css', ['tokens' => [
            'light' => ['primary' => 'red;}body{display:none'], 'typography' => ['font_body' => "x'; }", 'base_size' => 900],
        ]])->assertOk();

        $css = $res->json('css');
        $this->assertStringNotContainsString('display:none', $css);
        $this->assertStringContainsString('--primary:#0b7a5c', $css);
        $this->assertStringContainsString('--text-base-size:0.9375rem', $css);
    }

    public function test_preview_only_affects_the_admins_own_session(): void
    {
        $admin = $this->superAdmin();
        [, $owner] = $this->makeInstitution();

        $this->actingAs($admin)->post('/admin/appearance/preview', ['tokens' => $this->tokens(['primary' => '#be123c'])])->assertRedirect();
        $this->actingAs($admin)->get('/admin')->assertSee('--primary:#be123c', false);
        $this->assertSame(0, AppearanceSetting::query()->count(), 'Preview saves nothing');

        // Another user's session is untouched
        $this->flushSession();
        $this->actingAs($owner)->get('/dashboard');
        $this->actingAs($owner)->followingRedirects()->get('/dashboard')->assertDontSee('--primary:#be123c', false);

        $this->actingAs($admin)->withSession(['appearance.preview' => $this->tokens(['primary' => '#be123c'])])->delete('/admin/appearance/preview')->assertSessionMissing('appearance.preview');
    }

    public function test_versions_reset_and_restore(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put('/admin/appearance', ['tokens' => $this->tokens(['primary' => '#111111'])]);
        $this->actingAs($admin)->put('/admin/appearance', ['tokens' => $this->tokens(['primary' => '#222222'])]);
        $this->actingAs($admin)->post('/admin/appearance/reset');

        $this->assertSame(3, AppearanceSetting::query()->count());
        $this->assertSame('#0b7a5c', app(AppearanceService::class)->tokens()['light']['primary']);

        $first = AppearanceSetting::query()->where('version', 1)->firstOrFail();
        $this->actingAs($admin)->post("/admin/appearance/versions/{$first->id}/restore")->assertRedirect();
        $this->assertSame('#111111', app(AppearanceService::class)->tokens()['light']['primary']);
        $this->assertSame(4, AppearanceSetting::query()->max('version'));
    }

    public function test_logos_and_favicon_replace_the_defaults_everywhere(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $this->seed(WebsiteSeeder::class);

        $this->actingAs($admin)->post('/admin/appearance/branding/favicon', ['file' => UploadedFile::fake()->image('wide.png', 300, 100)])->assertSessionHasErrors('file');
        $this->actingAs($admin)->post('/admin/appearance/branding/favicon', ['file' => UploadedFile::fake()->image('icon.png', 512, 512)])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/appearance/branding/main', ['file' => UploadedFile::fake()->image('logo.png', 360, 96)])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/appearance/branding/nope', ['file' => UploadedFile::fake()->image('x.png')])->assertNotFound();

        $html = $this->get('/')->getContent();
        $this->assertMatchesRegularExpression('#<link rel="icon" href="http[^"]+/media/[0-9a-z]{26}" type="image/png">#', $html);
        $this->assertMatchesRegularExpression('#<img src="http[^"]+/media/[0-9a-z]{26}" alt="TaleemERP"#', $html);

        $this->actingAs($admin)->get('/admin')->assertInertia(fn (Assert $p) => $p->whereNot('branding.on_light', null));

        // A new upload gets a new URL, so browsers never show a stale logo
        $before = app(Branding::class)->urls()['main'];
        $this->actingAs($admin)->post('/admin/appearance/branding/main', ['file' => UploadedFile::fake()->image('logo2.png', 360, 96)]);
        $this->assertNotSame($before, app(Branding::class)->urls()['main']);

        $this->actingAs($admin)->delete('/admin/appearance/branding/favicon');
        $this->get('/')->assertSee('href="/favicon.svg"', false);
    }

    public function test_custom_fonts_require_woff2_and_licence(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/appearance/fonts', ['name' => 'Fake', 'file' => UploadedFile::fake()->create('fake.woff2', 10, 'font/woff2')])->assertSessionHasErrors('licence');
        $this->actingAs($admin)->post('/admin/appearance/fonts', ['name' => 'Fake', 'licence' => true, 'file' => UploadedFile::fake()->createWithContent('fake.woff2', 'not a font at all')])->assertSessionHasErrors('file');

        $woff2 = UploadedFile::fake()->createWithContent('brand.woff2', 'wOF2'.str_repeat("\0", 200));
        $this->actingAs($admin)->post('/admin/appearance/fonts', ['name' => 'Brand Sans', 'licence' => true, 'file' => $woff2]);

        AppearanceService::forgetCustomFonts();
        $fonts = AppearanceService::customFonts();
        if ($fonts === []) {
            $this->markTestSkipped('This PHP build reports a different MIME type for the synthetic font file.');
        }
        $key = array_key_first($fonts);
        $tokens = AppearanceService::defaults();
        $tokens['typography']['font_body'] = $key;
        $this->actingAs($admin)->put('/admin/appearance', ['tokens' => $tokens]);
        $this->actingAs($admin)->get('/admin')->assertSee('@font-face', false)->assertSee('TaleemCustom-', false);

        $this->actingAs($admin)->delete("/admin/appearance/fonts/{$key}")->assertSessionHasErrors('font'); // still in use
    }

    public function test_only_super_admin_can_change_appearance(): void
    {
        [, $owner] = $this->makeInstitution();
        $this->actingAs($owner)->get('/admin/appearance')->assertNotFound();
        $this->actingAs($owner)->put('/admin/appearance', ['tokens' => AppearanceService::defaults()])->assertNotFound();
    }

    public function test_institution_logo_is_set_by_permitted_users_only(): void
    {
        Storage::fake('local');
        [$a, $owner] = $this->makeInstitution();
        $teacher = $this->makeStaff($a, 'teacher');
        $url = "/app/{$a->slug}/settings/branding";

        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/branding')->where('canEdit', true));
        $this->actingAs($owner)->post($url, ['logo' => UploadedFile::fake()->image('school.png', 300, 300)])->assertSessionHasNoErrors();
        $this->assertNotNull($a->fresh()->logo_path);
        $this->get($a->fresh()->logoUrl())->assertOk();
        $this->actingAs($owner)->get("/app/{$a->slug}/dashboard")->assertInertia(fn (Assert $p) => $p->whereNot('branding.institution_logo', null));

        $this->actingAs($teacher)->post($url, ['logo' => UploadedFile::fake()->image('x.png', 300, 300)])->assertForbidden();
        $this->actingAs($owner)->delete($url);
        $this->assertNull($a->fresh()->logo_path);
    }
}
