<?php

namespace App\Http\Controllers\Admin;

use App\Core\Appearance\AppearanceService;
use App\Core\Audit\AuditLogger;
use App\Core\Branding\Branding;
use App\Core\Files\FileStorage;
use App\Core\Settings\PlatformSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\AppearanceSetting;
use App\Models\User;
use App\Modules\Cms\CmsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Super Admin → Appearance & Design Settings (tokens, fonts, branding, versions). */
class AppearanceController extends Controller
{
    public function __construct(private AppearanceService $appearance, private Branding $branding, private AuditLogger $audit) {}

    public function show(Request $request): Response
    {
        $active = $this->appearance->tokens();
        unset($active['_version']);
        $names = User::query()->whereIn('id', $this->appearance->history()->pluck('created_by')->filter())->pluck('name', 'id');

        return Inertia::render('admin/appearance', [
            'tokens' => $active,
            'defaults' => AppearanceService::defaults(),
            'previewing' => $request->session()->has('appearance.preview'),
            'draft' => $request->session()->get('appearance.preview'),
            'fonts' => [
                ...collect(AppearanceService::FONT_LABELS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'stack' => AppearanceService::FONTS[$key], 'custom' => false])->values(),
                ...collect(AppearanceService::customFonts())->map(fn ($f, $key) => ['key' => $key, 'label' => $f['name'], 'stack' => AppearanceService::fontStack($key), 'custom' => true, 'url' => route('media.show', ['uuid' => $f['uuid']])])->values(),
            ],
            'branding' => $this->branding->urls(),
            'versions' => $this->appearance->history()->map(fn (AppearanceSetting $v) => [
                'id' => $v->id, 'version' => $v->version, 'is_active' => $v->is_active, 'by' => $names[$v->created_by] ?? null, 'created_at' => $v->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /** CSS for unsaved tokens, used by the live preview frame. */
    public function css(Request $request): JsonResponse
    {
        $tokens = AppearanceService::normalize((array) $request->input('tokens', []));

        return response()->json([
            'css' => AppearanceService::toCss($tokens),
            'attrs' => ['data-button' => $tokens['shape']['button_style'], 'data-card' => $tokens['shape']['card_style'], 'data-input' => $tokens['shape']['input_style']],
        ]);
    }

    /** Sandboxed page with real components; receives draft CSS from the editor. */
    public function frame(): Response
    {
        return Inertia::render('appearance-frame', ['brand' => $this->branding->urls()]);
    }

    /** Apply unsaved tokens to this admin's own session only. */
    public function preview(Request $request): RedirectResponse
    {
        $request->validate(['tokens' => ['required', 'array']]);
        $request->session()->put('appearance.preview', AppearanceService::normalize($request->input('tokens')));
        $this->toast('Preview on — only you see these changes until you save.');

        return back();
    }

    public function stopPreview(Request $request): RedirectResponse
    {
        $request->session()->forget('appearance.preview');
        $this->toast('Preview ended.');

        return back();
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['tokens' => ['required', 'array']]);
        $row = $this->appearance->save($request->input('tokens'), $request->user()->id);
        $request->session()->forget('appearance.preview');
        $this->audit->log('appearance_saved', $row, "Appearance version {$row->version} saved");
        CmsCache::flush();
        $this->toast("Saved as version {$row->version} — the new look is live for everyone.");

        return back();
    }

    public function reset(Request $request): RedirectResponse
    {
        $row = $this->appearance->save(AppearanceService::defaults(), $request->user()->id);
        $request->session()->forget('appearance.preview');
        $this->audit->log('appearance_reset', $row, 'Appearance reset to defaults');
        $this->toast('Appearance reset to the default design.');

        return back();
    }

    public function restore(Request $request, AppearanceSetting $version): RedirectResponse
    {
        $row = $this->appearance->save($version->tokens, $request->user()->id);
        $this->audit->log('appearance_restored', $row, "Appearance version {$version->version} restored as version {$row->version}");
        $this->toast("Version {$version->version} restored (saved as version {$row->version}).");

        return back();
    }

    public function uploadBrand(Request $request, string $kind, FileStorage $files, TenantContext $tenant): RedirectResponse
    {
        abort_unless(array_key_exists($kind, Branding::KINDS), 404);
        $request->validate(['file' => ['required', 'file', 'max:1024']]);

        $file = $tenant->bypass(fn () => $files->store($request->file('file'), 'brand'));
        if ($kind === 'favicon') {
            [$w, $h] = @getimagesize(Storage::disk($file->disk)->path($file->path)) ?: [0, 0];
            if ($w < 32 || abs($w - $h) > 2) {
                return back()->withErrors(['file' => 'The favicon should be a square image, at least 32 × 32 pixels (512 × 512 recommended).']);
            }
        }
        $this->branding->set($kind, $file->uuid);
        $this->audit->log('branding_updated', null, Branding::KINDS[$kind].' updated');
        CmsCache::flush();
        $this->toast(Branding::KINDS[$kind].' updated everywhere.');

        return back();
    }

    public function removeBrand(string $kind): RedirectResponse
    {
        abort_unless(array_key_exists($kind, Branding::KINDS), 404);
        $this->branding->set($kind, null);
        CmsCache::flush();
        $this->toast(Branding::KINDS[$kind].' removed — the default is used.');

        return back();
    }

    public function uploadFont(Request $request, FileStorage $files, TenantContext $tenant, PlatformSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN \-]+$/u'],
            'file' => ['required', 'file', 'max:1024'],
            'licence' => ['accepted'],
        ], ['licence.accepted' => 'Please confirm you have a licence to use this font on the web.']);

        $list = AppearanceService::customFonts();
        if (count($list) >= 5) {
            return back()->withErrors(['file' => 'You can upload up to 5 fonts. Remove one first.']);
        }

        $file = $tenant->bypass(fn () => $files->store($request->file('file'), 'font'));
        $key = 'custom-'.Str::lower(Str::random(8));
        $settings->set(AppearanceService::CUSTOM_FONTS_KEY, [...collect($list)->map(fn ($f, $k) => ['key' => $k, ...$f])->values()->all(), ['key' => $key, 'name' => $data['name'], 'uuid' => $file->uuid]]);
        AppearanceService::forgetCustomFonts();
        $this->toast("Font “{$data['name']}” added. Choose it in Typography, then save.");

        return back();
    }

    public function removeFont(Request $request, string $key, PlatformSettings $settings): RedirectResponse
    {
        $tokens = $this->appearance->tokens();
        if (in_array($key, [$tokens['typography']['font_body'], $tokens['typography']['font_heading'], $tokens['typography']['font_dashboard']], true)) {
            return back()->withErrors(['font' => 'This font is in use. Choose another font in Typography and save first.']);
        }
        $settings->set(AppearanceService::CUSTOM_FONTS_KEY, collect(AppearanceService::customFonts())->except($key)->map(fn ($f, $k) => ['key' => $k, ...$f])->values()->all());
        AppearanceService::forgetCustomFonts();
        $this->toast('Font removed.');

        return back();
    }
}
