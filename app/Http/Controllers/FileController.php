<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves private uploads only to users of the owning institution. */
class FileController extends Controller
{
    public function show(Request $request, string $uuid): StreamedResponse
    {
        $file = StoredFile::query()->where('uuid', $uuid)->firstOrFail();
        $user = $request->user();

        $allowed = $user->isSuperAdmin()
            || ($file->institution_id !== null && (int) $file->institution_id === (int) $user->institution_id);

        abort_unless($allowed, 404);

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($file->disk)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $disposition);
    }
}
