<?php

namespace App\Modules\Cms;

use App\Core\Branding\Branding;
use App\Core\Phone\PhoneNumber;
use App\Models\Cms\CmsFaq;
use App\Models\Cms\CmsMenuItem;
use App\Models\Cms\CmsPage;
use App\Models\Cms\CmsSection;
use App\Models\Cms\CmsTestimonial;
use App\Models\Plan;
use App\Models\StoredFile;
use Illuminate\Support\Str;

/** Builds the data the public Blade pages render, with caching. */
class Website
{
    public function __construct(private Branding $branding) {}

    /**
     * Page meta + ready-to-render sections, or null when not found.
     * Drafts are only built (never cached) when $preview is true.
     *
     * @return array{page: array<string, mixed>, sections: list<array<string, mixed>>}|null
     */
    public function page(string $slug, bool $preview = false): ?array
    {
        if ($preview) {
            return $this->build($slug, true);
        }

        return CmsCache::remember("page.{$slug}", fn () => $this->build($slug, false));
    }

    /** @return array{page: array<string, mixed>, sections: list<array<string, mixed>>}|null */
    private function build(string $slug, bool $preview): ?array
    {
        $page = CmsPage::query()->where('slug', $slug)->with(['sections' => fn ($q) => $preview ? $q : $q->where('is_visible', true), 'ogImage'])->first();
        if (! $page || (! $preview && ! $page->isPublished())) {
            return null;
        }

        $types = SectionTypes::all();
        $sections = [];
        foreach ($page->sections as $section) {
            if (! isset($types[$section->type]) || ($preview && ! $section->is_visible)) {
                continue;
            }
            $content = $this->images(SectionTypes::sanitize($section->type, $section->content ?? []));
            $data = $this->extras($section->type, $content);
            if ($data === null) {
                continue; // e.g. testimonials section with no testimonials
            }
            $sections[] = ['id' => $section->id, 'type' => $section->type, 'template' => $types[$section->type]['template'], 's' => $data];
        }

        return [
            'page' => [
                'slug' => $page->slug,
                'title' => $page->title,
                'meta_title' => $page->meta_title ?: $page->title.' · TaleemERP',
                'meta_description' => $page->meta_description ?: '',
                'og_image' => $page->ogImage ? $this->mediaUrl($page->ogImage->uuid) : null,
                'status' => $page->status,
            ],
            'sections' => $sections,
        ];
    }

    /** Header/footer data shared by every public page. @return array<string, mixed> */
    public function site(): array
    {
        $site = CmsCache::remember('site', function () {
            $items = CmsMenuItem::query()->where('is_visible', true)->orderBy('sort_order')->orderBy('id')->get();
            $menu = fn (string $location) => $items->where('location', $location)->whereNull('parent_id')->values()->map(fn (CmsMenuItem $i) => [
                'label' => $i->label, 'url' => $i->url, 'new_tab' => $i->new_tab,
                'children' => $items->where('parent_id', $i->id)->values()->map(fn (CmsMenuItem $c) => ['label' => $c->label, 'url' => $c->url, 'icon' => $c->icon ?: 'circle-check', 'description' => $c->description, 'new_tab' => $c->new_tab])->all(),
            ])->all();

            return ['menus' => array_combine(array_keys(CmsMenuItem::LOCATIONS), array_map($menu, array_keys(CmsMenuItem::LOCATIONS)))];
        });

        $contact = array_filter(config('taleem.contact', []));
        $whatsapp = isset($contact['whatsapp']) ? PhoneNumber::whatsapp(PhoneNumber::normalize($contact['whatsapp'])) : null;

        return [
            ...$site,
            'contact' => $contact,
            'whatsappUrl' => $whatsapp ? "https://wa.me/{$whatsapp}" : null,
            'social' => array_filter(config('taleem.social', [])),
            'registerUrl' => route('register'),
            'brand' => $this->branding->urls(),
        ];
    }

    /** @param array<string, mixed> $s @return array<string, mixed>|null */
    private function extras(string $type, array $s): ?array
    {
        switch ($type) {
            case 'hero':
                if ($s['visual'] === 'app') {
                    // The slides are edited in one place: the "App screens" section, shown or hidden.
                    $section = CmsSection::query()->where('type', 'app_showcase')->orderBy('id')->first();
                    $app = SectionTypes::sanitize('app_showcase', $section?->content ?: AppShowcase::content());
                    $s['slides'] = AppShowcase::slides($app['items']);
                    $s['slides_note'] = $app['note'];
                    if (count($s['slides']) < AppShowcase::LEAST) {
                        $s['visual'] = 'dashboard';
                    }
                }
                break;
            case 'app_showcase':
                $s['slides'] = AppShowcase::slides($s['items']);
                break;
            case 'plans':
                $s['plans'] = Plan::query()->active()->where('is_public', true)->orderBy('sort_order')->orderBy('id')
                    ->get()->map(fn (Plan $p) => [
                        'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'features' => $p->features ?? [], 'featured' => (bool) $p->is_featured,
                        'limits' => array_filter([
                            'Students' => $p->max_students === null ? 'Unlimited' : number_format($p->max_students),
                            'Staff accounts' => $p->max_staff === null ? 'Unlimited' : number_format($p->max_staff),
                            'Branches' => $p->max_branches === null ? 'Unlimited' : number_format($p->max_branches),
                        ]),
                        'trial_days' => $p->trial_days,
                    ])->all();
                break;
            case 'testimonials':
                $s['items'] = CmsTestimonial::query()->where('is_visible', true)->with('photo')->orderBy('sort_order')->orderBy('id')->limit(max(1, $s['limit'] ?: 6))->get()
                    ->map(fn (CmsTestimonial $t) => [
                        'name' => $t->name, 'role' => $t->role, 'institution' => $t->institution, 'city' => $t->city, 'quote' => $t->quote, 'rating' => $t->rating,
                        'photo' => $t->photo ? $this->mediaUrl($t->photo->uuid) : null,
                    ])->all();
                if ($s['items'] === []) {
                    return null;
                }
                break;
            case 'faq':
                $faqs = CmsFaq::query()->where('is_visible', true)
                    ->when($s['source'] === 'home', fn ($q) => $q->where('on_home', true))
                    ->when($s['category'] !== '', fn ($q) => $q->where('category', $s['category']))
                    ->orderBy('sort_order')->orderBy('id')->get(['id', 'question', 'answer', 'category']);
                if ($faqs->isEmpty()) {
                    return null;
                }
                $s['groups'] = $s['source'] === 'all' && $s['category'] === ''
                    ? $faqs->groupBy('category')->map(fn ($g) => $g->map(fn ($f) => ['q' => $f->question, 'a' => $f->answer])->values()->all())->all()
                    : ['' => $faqs->map(fn ($f) => ['q' => $f->question, 'a' => $f->answer])->all()];
                break;
            case 'rich_text':
                $s['html'] = Str::markdown($s['body'], ['html_input' => 'escape', 'allow_unsafe_links' => false]);
                break;
        }

        return $s;
    }

    /** Adds image_url next to every image uuid (recursively, for list items). @param array<string, mixed> $data @return array<string, mixed> */
    private function images(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($key === 'image') {
                $file = is_string($value) ? StoredFile::query()->where('uuid', $value)->whereNull('institution_id')->first() : null;
                $data['image_url'] = $file ? $this->mediaUrl($file->uuid) : null;
            } elseif (is_array($value) && array_is_list($value)) {
                $data[$key] = array_map(fn ($v) => is_array($v) ? $this->images($v) : $v, $value);
            }
        }

        return $data;
    }

    public function mediaUrl(string $uuid): string
    {
        return route('media.show', ['uuid' => $uuid]);
    }
}
