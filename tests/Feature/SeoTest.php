<?php

namespace Tests\Feature;

use App\Core\Settings\PlatformSettings;
use App\Models\Cms\CmsFaq;
use App\Models\Cms\CmsPage;
use App\Models\Plan;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\IndexNow;
use App\Modules\Cms\Seo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Request;
use Tests\TestCase;

class SeoTest extends TestCase
{
    protected function tearDown(): void
    {
        // Pretending to be the live site turns on the trusted-hosts check, which is kept
        // in a static; reset it so later tests (other domains) are not affected.
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m), 'one JSON-LD block');
        $data = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);

        return collect($data['@graph'])->keyBy('@type')->all();
    }

    public function test_pages_describe_the_organisation_product_and_visible_faqs(): void
    {
        $home = $this->get('/')->assertOk();
        $graph = $this->jsonLd($home->getContent());
        $this->assertSame('TaleemERP', $graph['Organization']['name']);
        $this->assertSame('Pakistan', $graph['Organization']['areaServed']['name']);
        $this->assertSame('SoftwareApplication', $graph['SoftwareApplication']['@type']);
        $this->assertNotEmpty($graph['SoftwareApplication']['featureList']);
        $this->assertArrayNotHasKey('aggregateRating', $graph['SoftwareApplication'], 'no invented ratings');
        $this->assertArrayNotHasKey('offers', $graph['SoftwareApplication'], 'no invented prices');

        // FAQ structured data = exactly the questions shown on the page.
        $this->assertArrayHasKey('FAQPage', $graph);
        foreach ($graph['FAQPage']['mainEntity'] as $q) {
            $home->assertSee(e($q['name']), false);
        }
        $hidden = CmsFaq::query()->first();
        $hidden->update(['is_visible' => false]);
        CmsCache::flush();
        $names = collect($this->jsonLd($this->get('/')->getContent())['FAQPage']['mainEntity'] ?? [])->pluck('name');
        $this->assertNotContains($hidden->question, $names);

        // Inner pages carry a breadcrumb.
        $about = $this->jsonLd($this->get('/about')->assertOk()->getContent());
        $this->assertSame('Home', $about['BreadcrumbList']['itemListElement'][0]['name']);
    }

    public function test_share_image_and_social_tags_are_always_present(): void
    {
        $this->assertFileExists(public_path(Seo::DEFAULT_IMAGE));
        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:image" content="'.url(Seo::DEFAULT_IMAGE).'">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta property="og:locale" content="en_PK">', false)
            ->assertSee('href="'.url('/llms.txt').'"', false);
    }

    public function test_robots_welcomes_crawlers_on_public_pages_only_on_the_live_site(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee("Disallow: /\n", false); // local/staging: closed

        $this->app['env'] = 'production';
        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        foreach (['/admin', '/app/', '/account', '/register/done', '/reset-password', '/api/'] as $private) {
            $this->assertStringContainsString("Disallow: {$private}\n", $robots);
        }
        $this->assertStringContainsString("Allow: /\n", $robots);
        $this->assertStringNotContainsString("Disallow: /\n", $robots);
        $this->assertStringContainsString('Sitemap: '.route('sitemap'), $robots);
        $this->assertStringContainsString(url('/llms.txt'), $robots);
    }

    public function test_sitemap_lists_only_indexable_pages(): void
    {
        $this->get('/'); // seeds the website on a fresh install
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.url('/').'</loc>', $xml);
        $this->assertStringNotContainsString('<loc>'.route('login').'</loc>', $xml, 'noindex pages are not submitted');
        $this->assertStringNotContainsString('<loc>'.route('register').'</loc>', $xml);
    }

    public function test_llms_txt_summarises_the_site_from_real_content(): void
    {
        $this->get('/'); // seeds the website
        config(['taleem.contact.email' => 'support@example.test']);
        $res = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $text = $res->getContent();
        $this->assertStringStartsWith("# TaleemERP\n\n> ", $text);
        $this->assertStringContainsString('['.CmsPage::query()->where('slug', 'about')->value('title').']('.url('/about').')', $text);
        $this->assertStringContainsString('### '.CmsFaq::query()->where('is_visible', true)->orderBy('sort_order')->orderBy('id')->value('question'), $text);
        $this->assertStringContainsString('- Email: support@example.test', $text);
        $plan = Plan::query()->active()->where('is_public', true)->first();
        if ($plan) {
            $this->assertStringContainsString('Prices are given on request', $text);
            $this->assertStringContainsString('**'.$plan->name.'**', $text);
        }
        $this->assertDoesNotMatchRegularExpression('/Rs\.?\s?\d/', $text, 'no invented prices');
    }

    public function test_search_engine_codes_are_saved_from_the_tag_and_shown_on_public_pages(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put('/admin/settings', [
            'google_verification' => '<meta name="google-site-verification" content="AbC_123-xyz" />',
            'bing_verification' => '1234ABCD5678EF',
        ])->assertSessionHasNoErrors();
        $this->assertSame('AbC_123-xyz', app(PlatformSettings::class)->get('seo.google_verification'));
        auth()->logout();

        $this->get('/')->assertSee('<meta name="google-site-verification" content="AbC_123-xyz">', false)
            ->assertSee('<meta name="msvalidate.01" content="1234ABCD5678EF">', false);

        $this->actingAs($admin)->put('/admin/settings', ['google_verification' => '"><script>alert(1)</script>'])->assertSessionHasErrors('google_verification');
        $this->assertSame('AbC_123-xyz', app(PlatformSettings::class)->get('seo.google_verification'));
    }

    public function test_indexnow_tells_bing_about_changed_pages_with_a_public_key(): void
    {
        $this->get('/'); // seeds the website
        $indexNow = app(IndexNow::class);
        $key = $indexNow->key();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
        $this->get('/indexnow-key.txt')->assertOk()->assertSeeText($key);
        $this->assertFalse($indexNow->enabled(), 'never from local or test copies');

        Http::fakeSequence(IndexNow::ENDPOINT)->push('', 202)->push('', 429);
        $this->assertTrue($indexNow->due(), 'never sent from this address yet');
        $result = $indexNow->submit();
        $this->assertTrue($result['ok']);
        Http::assertSent(fn ($r) => $r->url() === IndexNow::ENDPOINT && $r['key'] === $key && $r['keyLocation'] === url('/indexnow-key.txt')
            && in_array(url('/'), $r['urlList'], true) && $r['host'] === parse_url(url('/'), PHP_URL_HOST));
        $this->assertFalse($indexNow->due());

        CmsCache::flush(); // any website edit
        $this->assertTrue($indexNow->due());

        $this->assertFalse($indexNow->submit()['ok']);
        $this->assertTrue(Cache::get('seo.indexnow_dirty'), 'retried next time');
        $this->actingAs($this->superAdmin())->post('/admin/settings/indexnow')->assertStatus(422);
    }
}
