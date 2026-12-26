<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Small answers for slow networks: if the app already has exactly this data
 * (same ETag), reply 304 with no body.
 */
trait RespondsWithEtag
{
    protected function etagJson(Request $request, array $payload): JsonResponse
    {
        $etag = sha1(json_encode($payload));
        if (trim((string) $request->header('If-None-Match'), '" ') === $etag) {
            return response()->json(null, 304)->setEtag($etag);
        }

        return response()->json($payload)->setEtag($etag);
    }
}
