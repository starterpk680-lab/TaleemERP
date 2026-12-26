<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsPage;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\Seo;
use App\Modules\Cms\Website;
use Database\Seeders\WebsiteSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Public website pages, rendered from the CMS. */
class PageController extends Controller
{
    public function __construct(private Website $website) {}

    public function home(Request $request): View
    {
        return $this->render($request, 'home');
    }

    public function show(Request $request, string $slug): View|RedirectResponse
    {
        return $slug === 'home' ? redirect('/', 301) : $this->render($request, $slug);
    }

    private function render(Request $request, string $slug): View
    {
        // Super Admins can preview drafts and hidden sections with ?preview=1
        $preview = $request->boolean('preview') && $request->user()?->hasPermission('platform.cms.manage');

        // Fresh install where the website content was never seeded: create it once.
        if (! CmsPage::query()->exists()) {
            app(WebsiteSeeder::class)->run();
            CmsCache::flush();
        }

        $data = $this->website->page($slug, $preview);
        abort_if($data === null, 404);

        return view('public.page', [...$data, 'site' => $this->website->site(), 'preview' => $preview]);
    }

    public function sitemap(): Response
    {
        $pages = CmsPage::query()->where('status', CmsPage::PUBLISHED)->where('in_sitemap', true)->orderByRaw("slug = 'home' desc")->orderBy('slug')->get(['slug', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($pages as $page) {
            $xml .= '<url><loc>'.e($page->url()).'</loc><lastmod>'.$page->updated_at?->toAtomString().'</lastmod><priority>'.($page->slug === 'home' ? '1.0' : '0.8').'</priority></url>';
        }
        // Sign-in and sign-up pages are not listed: they are app pages marked "noindex",
        // and listing them makes Google report "Submitted URL marked noindex".
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** /llms.txt: a plain summary of the site for AI assistants (llmstxt.org). */
    public function llms(Seo $seo): Response
    {
        $text = CmsCache::remember('llms', fn () => $seo->llmsTxt($this->website->site()));

        return response($text, 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function robots(): Response
    {
        if (! app()->environment('production')) {
            // keep staging/local copies out of search engines
            return response("User-agent: *\nDisallow: /\n\nSitemap: ".route('sitemap')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        // Search engines and AI assistants (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot,
        // Google-Extended, Bingbot…) are all welcome on the public pages. Private areas and
        // one-time pages are closed to every crawler.
        $private = ['/admin', '/app/', '/account', '/files/', '/welcome/', '/register/done', '/register/status', '/request-quote/done', '/forgot-password', '/reset-password', '/sms-pair', '/health/', '/api/', '/*?preview='];
        $lines = ['# TaleemERP. Summary for AI assistants: '.url('/llms.txt'), '', 'User-agent: *'];
        foreach ($private as $path) {
            $lines[] = 'Disallow: '.$path;
        }
        $lines[] = 'Allow: /';
        $lines[] = '';
        $lines[] = 'Sitemap: '.route('sitemap');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
