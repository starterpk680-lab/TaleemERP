<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsFaq;
use App\Modules\Cms\CmsCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FaqController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/cms/faqs', [
            'items' => CmsFaq::query()->orderBy('category')->orderBy('sort_order')->orderBy('id')->get(['id', 'question', 'answer', 'category', 'on_home', 'is_visible', 'sort_order']),
            'categories' => CmsFaq::query()->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CmsFaq::query()->create($this->data($request) + ['sort_order' => (int) CmsFaq::query()->max('sort_order') + 1]);
        $this->toast('Question added.');

        return back();
    }

    public function update(Request $request, CmsFaq $faq): RedirectResponse
    {
        $faq->update($this->data($request));
        $this->toast('Question saved.');

        return back();
    }

    public function destroy(CmsFaq $faq): RedirectResponse
    {
        $faq->delete();
        $this->toast('Question deleted.');

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'exists:cms_faqs,id']])['ids'];
        foreach ($ids as $order => $id) {
            CmsFaq::query()->whereKey($id)->update(['sort_order' => $order]);
        }
        CmsCache::flush();

        return back();
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'answer' => ['required', 'string', 'max:3000'],
            'category' => ['required', 'string', 'max:60'],
            'on_home' => ['boolean'],
            'is_visible' => ['boolean'],
        ]);
    }
}
