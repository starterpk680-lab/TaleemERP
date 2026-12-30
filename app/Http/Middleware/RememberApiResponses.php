<?php

namespace App\Http\Middleware;

use App\Core\Cache\DataVersion;
use App\Core\Tenancy\TenantContext;
use App\Support\LocalDate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes repeat app opens cheap (for app screens that send an ETag).
 *
 * - "Nothing changed": when the phone's copy (If-None-Match) matches the screen this
 *   person last got for the same school data version, answer 304 at once, without
 *   building the screen again.
 * - Short memory: a screen just built is reused for 30 seconds by the same person,
 *   while the school's data version is unchanged.
 *
 * The data version changes on any write for the school (see DataVersion), and the
 * date is part of the key, so nobody sees old data after a change or a new day.
 */
class RememberApiResponses
{
    public const BODY_SECONDS = 30;

    public const ETAG_SECONDS = 600;

    public function __construct(private DataVersion $versions, private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $request->isMethod('GET') || ! $user || ! config('taleem.api_cache', true)) {
            return $next($request);
        }
        $store = Cache::store(config('taleem.api_cache_store', 'api'));
        // Read the version before building: data written meanwhile gets a new version.
        $key = sha1(implode('|', [$user->id, $request->getRequestUri(), $this->versions->current($this->tenant->id()), LocalDate::today()->toDateString()]));
        // One entry per person and screen: its ETag, and the body for 30 seconds.
        $entry = $store->get('r:'.$key);
        $asked = trim((string) $request->header('If-None-Match'), '" W/');
        if (is_array($entry) && $asked !== '' && $asked === $entry['t']) {
            return response()->json(null, 304)->setEtag($entry['t'])->header('X-Remembered', 'unchanged');
        }
        if (is_array($entry) && $entry['b'] !== null && time() - $entry['at'] <= self::BODY_SECONDS) {
            return response($entry['b'], 200, ['Content-Type' => 'application/json'])->setEtag($entry['t'])->header('X-Remembered', 'copy');
        }

        $response = $next($request);
        $tag = trim((string) $response->headers->get('ETag'), '" W/');
        if ($tag !== '' && in_array($response->getStatusCode(), [200, 304], true)) {
            $body = $response->getStatusCode() === 200 ? $response->getContent() : null;
            $store->put('r:'.$key, ['t' => $tag, 'b' => $body, 'at' => time()], self::ETAG_SECONDS);
        }

        return $response;
    }
}
