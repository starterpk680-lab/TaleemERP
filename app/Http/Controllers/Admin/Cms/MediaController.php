<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Core\Files\FileStorage;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Image uploads for website content (platform files, served publicly from /media). */
class MediaController extends Controller
{
    public function store(Request $request, FileStorage $files, TenantContext $tenant): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:3072']]);
        $file = $tenant->bypass(fn () => $files->store($request->file('file'), 'cms'));

        return response()->json(['uuid' => $file->uuid, 'url' => route('media.show', ['uuid' => $file->uuid])], 201);
    }
}
