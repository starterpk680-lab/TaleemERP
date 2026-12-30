<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsPage;
use App\Models\Cms\CmsSection;
use App\Models\StoredFile;
use App\Modules\Cms\CmsIcons;
use App\Modules\Cms\SectionTypes;
use App\Modules\Cms\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Super Admin → Website → Pages. */
class PageController extends Controller
{
    /** Words that are application routes and can never be page addresses. */
    public const RESERVED = ['admin', 'app', 'api', 'login', 'logout', 'register', 'account', 'files', 'media', 'welcome', 'password', 'email', 'dashboard', 'request-quote', 'impersonation', 'build', 'storage', 'up', 'home', 'sitemap', 'robots', 'contact-us-form'];

    public function index(): Response
    {
        return Inertia::render('admin/cms/pages/index', [
            'pages' => CmsPage::query()->withCount(['sections', 'sections as visible_sections_count' => fn ($q) => $q->where('is_visible', true)])
                ->orderByRaw("slug = 'home' desc")->orderBy('title')->get()
                ->map(fn (CmsPage $p) => [
                    'id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'status' => $p->status, 'is_system' => $p->is_system,
                    'url' => $p->url(), 'sections' => $p->sections_count, 'visible_sections' => $p->visible_sections_count,
                    'updated_at' => $p->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => $this->slugRules(),
        ]);

        $page = CmsPage::query()->create([...$data, 'status' => CmsPage::DRAFT, 'meta_title' => $data['title'].' · TaleemERP']);
        $page->sections()->create(['type' => 'page_header', 'content' => SectionTypes::sanitize('page_header', ['title' => $data['title']]), 'sort_order' => 0]);
        $this->toast('Page created as a draft. Add sections, then publish it.');

        return redirect()->route('admin.cms.pages.edit', $page);
    }

    public function edit(CmsPage $page, Website $website): Response
    {
        $page->load(['sections', 'ogImage']);

        return Inertia::render('admin/cms/pages/edit', [
            'page' => [
                ...$page->only(['id', 'slug', 'title', 'meta_title', 'meta_description', 'status', 'is_system', 'in_sitemap']),
                'url' => $page->url(),
                'og_image' => $page->ogImage ? ['uuid' => $page->ogImage->uuid, 'url' => $website->mediaUrl($page->ogImage->uuid)] : null,
            ],
            'sections' => $page->sections->map(fn (CmsSection $s) => $this->sectionPayload($s, $website))->values(),
            'types' => collect(SectionTypes::all())->map(fn ($t, $key) => ['key' => $key, 'label' => $t['label'], 'description' => $t['description'], 'fields' => $t['fields']])->values(),
            'icons' => CmsIcons::names(),
        ]);
    }

    public function update(Request $request, CmsPage $page): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => $page->slug === 'home' ? ['prohibited'] : $this->slugRules($page),
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'status' => ['required', Rule::in([CmsPage::PUBLISHED, CmsPage::DRAFT])],
            'in_sitemap' => ['boolean'],
            'og_image' => ['nullable', 'string', Rule::exists('files', 'uuid')->whereNull('institution_id')->where('purpose', 'cms')],
        ]);

        if ($page->slug === 'home' && $data['status'] === CmsPage::DRAFT) {
            return back()->withErrors(['status' => 'The homepage must stay published.']);
        }

        $page->fill(collect($data)->except(['og_image'])->all());
        $page->og_image_id = ($data['og_image'] ?? null) ? StoredFile::query()->where('uuid', $data['og_image'])->value('id') : null;
        $page->updated_by = $request->user()->id;
        $page->save();
        $this->toast('Page settings saved.');

        return back();
    }

    public function destroy(CmsPage $page): RedirectResponse
    {
        if ($page->is_system) {
            return back()->withErrors(['page' => 'Core website pages cannot be deleted. Set it to draft to hide it.']);
        }
        $page->delete();
        $this->toast('Page deleted.');

        return redirect()->route('admin.cms.pages.index');
    }

    /** @return array<string, mixed> */
    public static function sectionPayload(CmsSection $s, Website $website): array
    {
        $content = SectionTypes::sanitize($s->type, $s->content ?? []);

        return [
            'id' => $s->id, 'type' => $s->type, 'is_visible' => $s->is_visible, 'sort_order' => $s->sort_order,
            'content' => $content,
            // uuid → url for image previews in the editor
            'images' => self::imageUrls($content, $website),
        ];
    }

    /** @param array<string, mixed> $content @return array<string, string> */
    private static function imageUrls(array $content, Website $website): array
    {
        $out = [];
        array_walk_recursive($content, function ($v, $k) use (&$out, $website) {
            if ($k === 'image' && is_string($v)) {
                $out[$v] = $website->mediaUrl($v);
            }
        });

        return $out;
    }

    /** @return list<mixed> */
    private function slugRules(?CmsPage $ignore = null): array
    {
        return ['required', 'string', 'max:78', 'regex:/^[a-z0-9][a-z0-9-]*$/', Rule::notIn(self::RESERVED), Rule::unique('cms_pages', 'slug')->ignore($ignore?->id)];
    }
}
