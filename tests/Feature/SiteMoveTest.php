<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving the whole website to a new domain without cutting anyone off. */
class SiteMoveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://new-school-erp.pk', 'app.old_urls' => ['https://taleemerp.store']]);
    }

    public function test_old_address_pages_go_to_the_new_one_and_apps_learn_it(): void
    {
        // A web page on the old domain goes to the same page on the new domain.
        $this->get('https://taleemerp.store/login?x=1')->assertStatus(301)->assertRedirect('https://new-school-erp.pk/login?x=1');
        $this->get('https://www.taleemerp.store/pricing')->assertStatus(301)->assertRedirect('https://new-school-erp.pk/pricing');
        // App calls on the old domain keep working and carry the new address.
        $this->getJson('https://taleemerp.store/api/v1/schools?q=al')->assertOk()->assertHeader('X-Taleem-Base-Url', 'https://new-school-erp.pk/');
        // On the new domain itself: no redirect, same header.
        $this->get('https://new-school-erp.pk/login')->assertOk();
        $this->getJson('https://new-school-erp.pk/api/v1/schools?q=al')->assertOk()->assertHeader('X-Taleem-Base-Url', 'https://new-school-erp.pk/');
        // www. of the official address goes to the official address (one site for Google, not two).
        $this->get('https://www.new-school-erp.pk/pricing?a=1')->assertStatus(301)->assertRedirect('https://new-school-erp.pk/pricing?a=1');
        // Without OLD_APP_URLS nothing is redirected.
        config(['app.old_urls' => []]);
        $this->get('https://taleemerp.store/login')->assertOk();
    }

    public function test_links_for_search_engines_always_use_the_official_address(): void
    {
        $this->get('https://new-school-erp.pk/'); // seeds the website
        AppServiceProvider::pinRootUrl(); // done on the live site (production)

        // Opened over plain http: canonical, share and structured-data links still say https://new-school-erp.pk.
        $html = $this->get('http://new-school-erp.pk/about')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="https://new-school-erp.pk/about">', $html);
        $this->assertStringNotContainsString('http://new-school-erp.pk', $html);
        $this->assertStringContainsString('<loc>https://new-school-erp.pk</loc>', $this->get('http://new-school-erp.pk/sitemap.xml')->getContent());
    }

    public function test_saved_links_are_moved_to_the_new_domain(): void
    {
        DB::table('platform_settings')->insert(['key' => 'test.links', 'value' => json_encode(['img' => 'https://taleemerp.store/media/abc', 'mail' => 'no-reply@taleemerp.store', 'other' => 'https://example.com/x'])]);
        $read = fn () => json_decode(DB::table('platform_settings')->where('key', 'test.links')->value('value'), true);

        $this->artisan('taleem:change-domain', ['old' => 'https://taleemerp.store'])->expectsOutputToContain('would change')->assertSuccessful();
        $this->assertSame('https://taleemerp.store/media/abc', $read()['img']); // preview changes nothing

        $this->artisan('taleem:change-domain', ['old' => 'https://taleemerp.store', '--apply' => true])->assertSuccessful();
        $this->assertSame('https://new-school-erp.pk/media/abc', $read()['img']);
        $this->assertSame('no-reply@taleemerp.store', $read()['mail']); // emails are not links
        $this->assertSame('https://example.com/x', $read()['other']);

        $this->artisan('taleem:change-domain', ['old' => 'not-a-url'])->assertFailed();
    }

    public function test_doctor_lists_what_is_ready_and_how_to_fix_the_rest(): void
    {
        $this->superAdmin();
        config(['app.url' => 'http://localhost', 'app.env' => 'testing']);

        $this->artisan('taleem:doctor', ['--no-web' => true])
            ->expectsOutputToContain('✓ Main database')
            ->expectsOutputToContain('✓ Super admin account')
            ->expectsOutputToContain('APP_URL must be the full https:// address')
            ->expectsOutputToContain('Set APP_ENV=production')
            ->assertExitCode(1);

        config(['app.url' => 'https://school.example', 'app.env' => 'production', 'app.debug' => false]);
        $this->artisan('taleem:doctor', ['--no-web' => true])
            ->doesntExpectOutputToContain('APP_URL must be')
            ->doesntExpectOutputToContain('Set APP_ENV=production');
    }
}
