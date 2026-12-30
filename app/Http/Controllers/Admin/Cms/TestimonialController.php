<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsTestimonial;
use App\Models\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Testimonials shown by the "Testimonials" website section. Only add real, permitted quotes. */
class TestimonialController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/cms/testimonials', [
            'items' => CmsTestimonial::query()->with('photo')->orderBy('sort_order')->orderBy('id')->get()->map(fn (CmsTestimonial $t) => [
                ...$t->only(['id', 'name', 'role', 'institution', 'city', 'quote', 'rating', 'is_visible', 'sort_order']),
                'photo' => $t->photo ? ['uuid' => $t->photo->uuid, 'url' => route('media.show', ['uuid' => $t->photo->uuid])] : null,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CmsTestimonial::query()->create($this->data($request) + ['sort_order' => (int) CmsTestimonial::query()->max('sort_order') + 1]);
        $this->toast('Testimonial added.');

        return back();
    }

    public function update(Request $request, CmsTestimonial $testimonial): RedirectResponse
    {
        $testimonial->update($this->data($request));
        $this->toast('Testimonial saved.');

        return back();
    }

    public function destroy(CmsTestimonial $testimonial): RedirectResponse
    {
        $testimonial->delete();
        $this->toast('Testimonial deleted.');

        return back();
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['nullable', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'quote' => ['required', 'string', 'max:1000'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'is_visible' => ['boolean'],
            'photo' => ['nullable', 'string', Rule::exists('files', 'uuid')->whereNull('institution_id')->where('purpose', 'cms')],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Please confirm this is a real testimonial you have permission to publish.']);

        $data['photo_id'] = ($data['photo'] ?? null) ? StoredFile::query()->where('uuid', $data['photo'])->value('id') : null;

        return collect($data)->except(['photo', 'confirm'])->all();
    }
}
