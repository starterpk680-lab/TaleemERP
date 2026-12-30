<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsPage;
use App\Models\Cms\CmsSection;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\SectionTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Sections of a page: add, edit, show/hide, reorder, duplicate, delete. */
class SectionController extends Controller
{
    public function store(Request $request, CmsPage $page): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(SectionTypes::all()))], 'after' => ['nullable', 'integer']]);

        DB::transaction(function () use ($page, $data) {
            $position = ($data['after'] ?? null) !== null ? (int) $page->sections()->whereKey($data['after'])->value('sort_order') + 1 : (int) $page->sections()->max('sort_order') + 1;
            $page->sections()->where('sort_order', '>=', $position)->increment('sort_order');
            $page->sections()->create([
                'type' => $data['type'],
                'content' => SectionTypes::sanitize($data['type'], ['title' => SectionTypes::all()[$data['type']]['label']]),
                'sort_order' => $position,
            ]);
        });
        $this->toast('Section added. Edit it to add your content.');

        return back();
    }

    public function update(Request $request, CmsSection $section): RedirectResponse
    {
        $request->validate(['content' => ['required', 'array']]);
        $section->update(['content' => SectionTypes::sanitize($section->type, $request->input('content'))]);
        $section->page->forceFill(['updated_by' => $request->user()->id])->touch();
        $this->toast('Section saved — the website is updated.');

        return back();
    }

    public function toggle(CmsSection $section): RedirectResponse
    {
        $section->update(['is_visible' => ! $section->is_visible]);
        $this->toast($section->is_visible ? 'Section shown on the website.' : 'Section hidden from the website.');

        return back();
    }

    public function duplicate(CmsSection $section): RedirectResponse
    {
        DB::transaction(function () use ($section) {
            CmsSection::query()->where('page_id', $section->page_id)->where('sort_order', '>', $section->sort_order)->increment('sort_order');
            $copy = $section->replicate();
            $copy->sort_order = $section->sort_order + 1;
            $copy->is_visible = false;
            $copy->save();
        });
        $this->toast('Section duplicated (hidden until you show it).');

        return back();
    }

    public function destroy(CmsSection $section): RedirectResponse
    {
        $section->delete();
        $this->toast('Section deleted.');

        return back();
    }

    public function reorder(Request $request, CmsPage $page): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $owned = $page->sections()->pluck('id')->all();
        abort_unless(count($ids) === count($owned) && array_diff($ids, $owned) === [], 422, 'Section list is out of date. Refresh the page.');

        DB::transaction(function () use ($ids) {
            foreach ($ids as $order => $id) {
                CmsSection::query()->whereKey($id)->update(['sort_order' => $order]);
            }
        });
        CmsCache::flush(); // bulk update skips model events

        return back();
    }
}
