<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public, cacheable institution logo (shown on the school's login page). */
class BrandingController extends Controller
{
    public function institutionLogo(string $institution): StreamedResponse
    {
        $model = Institution::query()->where('slug', $institution)->whereNotNull('logo_path')->firstOrFail();

        abort_unless(Storage::disk('local')->exists($model->logo_path), 404);

        return Storage::disk('local')->response($model->logo_path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
