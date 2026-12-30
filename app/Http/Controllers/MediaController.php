<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public website media (CMS images, platform logos, custom fonts).
 * Only platform-level files with a public purpose are served; institution
 * files always go through the authorised /files route.
 */
class MediaController extends Controller
{
    public const PUBLIC_PURPOSES = ['cms', 'brand', 'font'];

    public function show(string $uuid): StreamedResponse
    {
        $file = StoredFile::query()->where('uuid', $uuid)->whereNull('institution_id')->whereIn('purpose', self::PUBLIC_PURPOSES)->firstOrFail();
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->response($file->path, null, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}
