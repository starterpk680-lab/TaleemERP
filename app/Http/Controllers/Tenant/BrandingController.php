<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Files\FileStorage;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The institution's own logo — shown in its dashboard, sign-in page and (later)
 * on receipts, report cards and papers. It never changes the platform branding.
 */
class BrandingController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function show(Request $request): Response
    {
        $institution = $this->tenant->require();

        return Inertia::render('tenant/branding', [
            'logo' => $institution->logoUrl(),
            'canEdit' => $request->user()->hasPermission('settings.edit'),
        ]);
    }

    public function update(Request $request, FileStorage $files): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.edit'), 403);
        $request->validate(['logo' => ['required', 'file', 'max:1024']]);

        $institution = $this->tenant->require();
        $file = $files->store($request->file('logo'), 'logo', 'logo');
        $institution->forceFill(['logo_path' => $file->path])->save();
        $this->toast('Logo updated.');

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('settings.edit'), 403);
        $this->tenant->require()->forceFill(['logo_path' => null])->save();
        $this->toast('Logo removed.');

        return back();
    }
}
