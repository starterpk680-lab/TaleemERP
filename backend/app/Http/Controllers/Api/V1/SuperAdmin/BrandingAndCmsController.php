<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CmsSection;
use App\Models\ContactInquiry;
use App\Models\Testimonial;
use App\Services\AuditLogService;
use App\Services\BrandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandingAndCmsController extends Controller
{
    public function __construct(
        private readonly BrandingService $brandingService,
        private readonly AuditLogService $audit
    ) {
    }

    public function showBranding(): JsonResponse
    {
        return response()->json(['data' => $this->brandingService->getCurrent()]);
    }

    public function updateBranding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform_name' => ['required', 'string', 'min:2', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'primary_color' => ['nullable', 'string', 'max:20'],
            'secondary_color' => ['nullable', 'string', 'max:20'],
            'appearance_settings' => ['nullable', 'array'],
            'appearance_settings.body_font' => ['nullable', 'in:Inter,Plus Jakarta Sans,system-ui,Roboto'],
            'appearance_settings.heading_font' => ['nullable', 'in:Inter,Plus Jakarta Sans,system-ui,Roboto'],
            'appearance_settings.base_font_size' => ['nullable', 'integer', 'min:12', 'max:18'],
            'appearance_settings.heading_weight' => ['nullable', 'integer', 'in:600,700,800'],
            'appearance_settings.line_height' => ['nullable', 'numeric', 'min:1.3', 'max:1.8'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'image', 'mimes:png,ico,webp,svg', 'max:1024'],
        ]);

        $payload = [
            'platform_name' => $validated['platform_name'],
            'tagline' => $validated['tagline'] ?? null,
            'primary_color' => $validated['primary_color'] ?? '#2563EB',
            'secondary_color' => $validated['secondary_color'] ?? '#6D28D9',
            'appearance_settings' => array_merge(
                BrandingService::defaultAppearance(),
                $validated['appearance_settings'] ?? []
            ),
        ];

        if ($request->hasFile('logo')) {
            $payload['logo_path'] = $request->file('logo')->store('branding', 'public');
        }
        if ($request->hasFile('favicon')) {
            $payload['favicon_path'] = $request->file('favicon')->store('branding', 'public');
        }

        $updated = $this->brandingService->updateBranding($payload);
        $this->audit->record('update', 'PlatformBranding', 1, null, $updated, null, null, $request);

        return response()->json([
            'message' => 'Platform branding updated globally.',
            'data' => $updated,
        ]);
    }

    public function listCmsSections(): JsonResponse
    {
        return response()->json([
            'data' => CmsSection::orderBy('sort_order')->get(),
        ]);
    }

    public function upsertCmsSection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'section_key' => ['required', 'string', 'max:80'],
            'title' => ['nullable', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string'],
            'content_json' => ['nullable', 'array'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
        ]);

        $section = CmsSection::updateOrCreate(
            ['section_key' => $validated['section_key']],
            $validated
        );

        $this->audit->record('update', 'CmsSection', $section->id, null, $validated, null, null, $request);

        return response()->json(['message' => 'CMS section saved.', 'data' => $section]);
    }

    public function testimonials(): JsonResponse
    {
        return response()->json(['data' => Testimonial::orderBy('sort_order')->get()]);
    }

    public function storeTestimonial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'author_name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'institution_name' => ['required', 'string', 'max:180'],
            'quote' => ['required', 'string', 'max:1000'],
            'is_placeholder' => ['boolean'],
            'is_published' => ['boolean'],
        ]);

        $item = Testimonial::create($validated);

        return response()->json(['message' => 'Testimonial saved.', 'data' => $item], 201);
    }

    public function inquiries(): JsonResponse
    {
        return response()->json(ContactInquiry::latest()->paginate(15));
    }

    public function updateInquiryStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:new,contacted,closed']]);
        $inquiry = ContactInquiry::findOrFail($id);
        $inquiry->update(['status' => $validated['status']]);

        return response()->json(['message' => 'Inquiry updated.', 'data' => $inquiry]);
    }
}
