<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Open on website" from the app, already signed in. Screens with many fields stay
 * on the website; the app asks for a one-time link to one page of the person's own
 * school. The link works once, within 2 minutes, for this person only; the website
 * then applies its own permission checks to the page as usual.
 */
class WebLinkController extends Controller
{
    public const TTL_SECONDS = 120;

    public function store(Request $request, TenantContext $tenant): JsonResponse
    {
        $data = $request->validate(['to' => ['nullable', 'string', 'max:200']]);
        $to = self::safePath($data['to'] ?? '');
        $token = Str::random(48);
        Cache::put('weblink:'.hash('sha256', $token), ['user' => $request->user()->id, 'institution' => $tenant->id(), 'to' => $to], self::TTL_SECONDS);
        $slug = $tenant->require()->slug;

        return response()->json([
            'url' => url("/app/{$slug}/from-app/{$token}"),
            'expires_in' => self::TTL_SECONDS,
        ]);
    }

    /** A page inside the school's area: letters, digits, "-", "_", "/", "?=&". Anything else → the home page. */
    public static function safePath(string $to): string
    {
        $to = ltrim(trim($to), '/');
        if ($to === '' || str_contains($to, '..') || str_contains($to, '//') || str_contains($to, '\\') || ! preg_match('#^[A-Za-z0-9_\-/]+(\?[A-Za-z0-9_\-=&%.]*)?$#', $to)) {
            return '';
        }

        return $to;
    }
}
