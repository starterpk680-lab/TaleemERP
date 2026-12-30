<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsMenuItem;
use App\Models\Cms\CmsPage;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\CmsIcons;
use App\Modules\Cms\SectionTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Header and footer navigation. */
class MenuController extends Controller
{
    public function index(): Response
    {
        $items = CmsMenuItem::query()->orderBy('sort_order')->orderBy('id')->get();

        return Inertia::render('admin/cms/menus', [
            'locations' => CmsMenuItem::LOCATIONS,
            'items' => $items->map(fn (CmsMenuItem $i) => $i->only(['id', 'location', 'parent_id', 'label', 'url', 'icon', 'description', 'new_tab', 'is_visible', 'sort_order']))->values(),
            'pages' => CmsPage::query()->orderBy('title')->get(['title', 'slug'])->map(fn ($p) => ['title' => $p->title, 'url' => $p->slug === 'home' ? '/' : '/'.$p->slug]),
            'icons' => CmsIcons::names(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->data($request);
        CmsMenuItem::query()->create($data + ['sort_order' => (int) CmsMenuItem::query()->where('location', $data['location'])->where('parent_id', $data['parent_id'] ?? null)->max('sort_order') + 1]);
        $this->toast('Link added.');

        return back();
    }

    public function update(Request $request, CmsMenuItem $menuItem): RedirectResponse
    {
        $menuItem->update($this->data($request, $menuItem));
        $this->toast('Link saved.');

        return back();
    }

    public function destroy(CmsMenuItem $menuItem): RedirectResponse
    {
        $menuItem->delete();
        $this->toast('Link removed.');

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'exists:cms_menu_items,id']])['ids'];
        foreach ($ids as $order => $id) {
            CmsMenuItem::query()->whereKey($id)->update(['sort_order' => $order]);
        }
        CmsCache::flush();

        return back();
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?CmsMenuItem $item = null): array
    {
        $data = $request->validate([
            'location' => ['required', Rule::in(array_keys(CmsMenuItem::LOCATIONS))],
            'parent_id' => ['nullable', 'integer', Rule::exists('cms_menu_items', 'id')->whereNull('parent_id')->where('location', 'header'), Rule::notIn(array_filter([$item?->id]))],
            'label' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:300'],
            'icon' => ['nullable', Rule::in(CmsIcons::names())],
            'description' => ['nullable', 'string', 'max:150'],
            'new_tab' => ['boolean'],
            'is_visible' => ['boolean'],
        ]);

        if (SectionTypes::url($data['url']) === '') {
            throw ValidationException::withMessages(['url' => 'Use a page address like /pricing, an anchor like #faq, or a full https:// link.']);
        }
        if ($data['location'] !== 'header') {
            $data['parent_id'] = null; // only the header has dropdowns
        }

        return $data;
    }
}
