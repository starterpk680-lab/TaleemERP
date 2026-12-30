<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Communication\SmsSettingsController;
use App\Modules\Platform\Services\AppReleases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** /download page, and the "latest version" check the apps use to update themselves. */
class DownloadController extends Controller
{
    public function __construct(private AppReleases $releases) {}

    public function page(): Response
    {
        return Inertia::render('public/download', [
            'apps' => collect(array_keys(AppReleases::APPS))->map(fn ($k) => $this->releases->latest($k) ?? ['app' => $k, ...AppReleases::APPS[$k], 'version_code' => null])->values(),
            'pageUrl' => url('/download'),
            'qr' => SmsSettingsController::qrSvg(url('/download')),
        ]);
    }

    public function latest(Request $request): JsonResponse
    {
        $app = (string) $request->query('app', 'main');
        $r = $this->releases->latest($app);

        return $r
            ? response()->json($r)->header('Cache-Control', 'public, max-age=300')
            : response()->json(['message' => 'No release has been uploaded yet.'], 404);
    }
}
