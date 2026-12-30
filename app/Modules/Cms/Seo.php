<?php

namespace App\Modules\Cms;

use App\Core\Settings\PlatformSettings;
use App\Models\Cms\CmsFaq;
use App\Models\Cms\CmsPage;
use App\Models\Plan;
use Illuminate\Support\Str;

/**
 * What search engines and AI tools read about the public website:
 *  - structured data (schema.org JSON-LD) for every page,
 *  - /llms.txt, a plain summary written for AI assistants,
 *  - search-engine verification codes (Settings → Search engines).
 *
 * Everything is built from the website's own content (CMS pages, FAQs, plans,
 * contact settings). Nothing is invented: no ratings, prices or customer counts.
 */
class Seo
{
    public const DEFAULT_IMAGE = '/images/og-default.png';

    public function __construct(private PlatformSettings $settings) {}

    /**
     * @param  array<string, mixed>  $page  Website::page()['page']
     * @param  list<array<string, mixed>>  $sections
     * @param  array<string, mixed>  $site
     */
    public function jsonLd(array $page, array $sections, array $site): string
    {
        $home = url('/');
        $url = $page['slug'] === 'home' ? $home : url('/'.$page['slug']);
        $org = ['@id' => $home.'#organization'];
        $graph = [];

        $graph[] = array_filter([
            '@type' => 'Organization',
            '@id' => $org['@id'],
            'name' => 'TaleemERP',
            'url' => $home,
            'logo' => url($site['brand']['main'] ?? '/apple-touch-icon.png'),
            'email' => $site['contact']['email'] ?? null,
            'telephone' => $site['contact']['phone'] ?? null,
            'areaServed' => ['@type' => 'Country', 'name' => 'Pakistan'],
            'sameAs' => array_values($site['social'] ?? []) ?: null,
        ]);
        $graph[] = [
            '@type' => 'WebSite',
            '@id' => $home.'#website',
            'name' => 'TaleemERP',
            'url' => $home,
            'inLanguage' => 'en-PK',
            'publisher' => $org,
        ];
        $graph[] = array_filter([
            '@type' => 'WebPage',
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $page['meta_title'],
            'description' => $page['meta_description'] ?: null,
            'inLanguage' => 'en-PK',
            'isPartOf' => ['@id' => $home.'#website'],
            'about' => ['@id' => $home.'#software'],
            'breadcrumb' => $page['slug'] === 'home' ? null : ['@id' => $url.'#breadcrumb'],
        ]);
        if ($page['slug'] !== 'home') {
            $graph[] = [
                '@type' => 'BreadcrumbList',
                '@id' => $url.'#breadcrumb',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $home],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $page['title'], 'item' => $url],
                ],
            ];
        }

        // The product itself, on every page so any page can answer "what is TaleemERP?".
        $features = collect($site['menus']['footer_platform'] ?? [])->pluck('label')->merge(
            collect($site['menus']['header'] ?? [])->flatMap(fn ($i) => collect($i['children'] ?? [])->pluck('label'))
        )->map(fn ($l) => trim((string) $l))->filter(fn ($l) => $l !== '' && ! Str::startsWith(Str::lower($l), ['all ', 'for ']))->unique()->values()->all();
        $graph[] = array_filter([
            '@type' => 'SoftwareApplication',
            '@id' => $home.'#software',
            'name' => 'TaleemERP',
            'url' => $home,
            'description' => $this->summary(),
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'School management software',
            'operatingSystem' => 'Web browser, Android',
            'inLanguage' => 'en',
            'audience' => ['@type' => 'EducationalAudience', 'educationalRole' => 'administrator', 'audienceType' => 'Schools, academies, coaching centres and tuition centres in Pakistan'],
            'featureList' => $features ?: null,
            'provider' => $org,
        ]);

        // FAQ answers that are on this page (only what visitors can see).
        $faqs = [];
        foreach ($sections as $section) {
            if (($section['type'] ?? '') === 'faq') {
                foreach ($section['s']['groups'] ?? [] as $items) {
                    foreach ($items as $f) {
                        $faqs[] = ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $this->plain($f['a'])]];
                    }
                }
            }
        }
        if ($faqs !== []) {
            $graph[] = ['@type' => 'FAQPage', '@id' => $url.'#faq', 'mainEntity' => $faqs];
        }

        return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** One-sentence description of the product (home page description). */
    public function summary(): string
    {
        $home = CmsPage::query()->where('slug', 'home')->value('meta_description');

        return trim((string) $home) ?: 'TaleemERP is school and academy management software for Pakistan: admissions, students, attendance, exams, fees, staff and payroll in one system.';
    }

    /**
     * /llms.txt (llmstxt.org): a short Markdown guide to the site for AI assistants.
     *
     * @param  array<string, mixed>  $site
     */
    public function llmsTxt(array $site): string
    {
        $pages = CmsPage::query()->where('status', CmsPage::PUBLISHED)->where('in_sitemap', true)
            ->orderByRaw("slug = 'home' desc")->orderBy('slug')->get(['slug', 'title', 'meta_description']);
        $faqs = CmsFaq::query()->where('is_visible', true)->orderBy('sort_order')->orderBy('id')->get(['question', 'answer']);
        $contact = $site['contact'] ?? [];

        $out = ['# TaleemERP', '', '> '.$this->summary(), ''];
        $out[] = 'TaleemERP is an online system used in a web browser and an Android app. Each institution gets its own private workspace.';
        $out[] = '';
        $plans = Plan::query()->active()->where('is_public', true)->orderBy('sort_order')->orderBy('id')->get();
        if ($plans->isNotEmpty()) {
            $out[] = '## Plans';
            $out[] = 'Prices are given on request ([request a quote]('.route('quote').')).';
            foreach ($plans as $p) {
                $limits = implode(', ', array_filter([
                    ($p->max_students === null ? 'unlimited' : number_format($p->max_students)).' students',
                    ($p->max_staff === null ? 'unlimited' : number_format($p->max_staff)).' staff accounts',
                    ($p->max_branches === null ? 'unlimited' : number_format($p->max_branches)).' branch'.($p->max_branches === 1 ? '' : 'es'),
                    $p->trial_days ? $p->trial_days.'-day free trial' : null,
                ]));
                $out[] = '- **'.$p->name.'**: '.$limits.($p->description ? '. '.$this->plain($p->description) : '');
            }
            $out[] = '';
        }
        $out[] = '## Pages';
        foreach ($pages as $p) {
            $out[] = '- ['.$p->title.']('.$p->url().')'.($p->meta_description ? ': '.$this->plain($p->meta_description) : '');
        }
        $out[] = '';
        $out[] = '## Get started';
        $out[] = '- [Register an institution]('.route('register').'): free trial after approval';
        $out[] = '- [Request a quote]('.route('quote').')';
        $out[] = '- [Sign in]('.route('login').')';
        if ($faqs->isNotEmpty()) {
            $out[] = '';
            $out[] = '## Frequently asked questions';
            foreach ($faqs as $f) {
                $out[] = '';
                $out[] = '### '.$this->plain($f->question);
                $out[] = $this->plain($f->answer);
            }
        }
        $contactLines = array_filter([
            isset($contact['email']) ? '- Email: '.$contact['email'] : null,
            isset($contact['phone']) ? '- Phone: '.$contact['phone'] : null,
            ($site['whatsappUrl'] ?? null) ? '- WhatsApp: '.$site['whatsappUrl'] : null,
            isset($contact['address']) ? '- Address: '.$contact['address'] : null,
            '- Contact form: '.url('/contact'),
        ]);
        $out[] = '';
        $out[] = '## Contact';
        array_push($out, ...$contactLines);

        return implode("\n", $out)."\n";
    }

    /** @return array{google: string|null, bing: string|null} */
    public function verification(): array
    {
        return [
            'google' => $this->settings->get('seo.google_verification') ?: null,
            'bing' => $this->settings->get('seo.bing_verification') ?: null,
        ];
    }

    /**
     * Accepts the code itself or the whole tag Google/Bing show
     * (<meta name="google-site-verification" content="abc" />) and keeps only the code.
     */
    public static function verificationCode(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $input, $m)) {
            $input = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-\.=]{6,128}$/', $input) ? $input : null;
    }

    private function plain(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags(Str::markdown($text, ['html_input' => 'strip']))));
    }
}
