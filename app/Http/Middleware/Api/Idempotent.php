<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safe retries for the app. When a phone on a weak network sends the same
 * request twice (same Idempotency-Key header), the second one gets the first
 * one's answer instead of doing the work again. Only successful answers are
 * remembered, so a request that failed can be fixed and sent again. Keys are
 * per user and kept for 2 days.
 */
class Idempotent
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');
        $user = $request->user();
        if ($key === '' || ! $user) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            return new JsonResponse(['message' => 'Invalid Idempotency-Key header.'], 400);
        }
        $route = mb_substr($request->method().' '.$request->path(), 0, 120);

        $seen = DB::table('api_idempotency_keys')->where('user_id', $user->id)->where('key', $key)->first();
        if ($seen) {
            if ($seen->route !== $route) {
                return new JsonResponse(['message' => 'This Idempotency-Key was already used for a different request.'], 422);
            }

            return (new JsonResponse(json_decode($seen->body, true), $seen->status))->header('Idempotent-Replayed', 'true');
        }

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            DB::table('api_idempotency_keys')->insertOrIgnore([
                'user_id' => $user->id, 'key' => $key, 'route' => $route,
                'status' => $response->getStatusCode(), 'body' => $response->getContent(), 'created_at' => now(),
            ]);
        }

        return $response;
    }
}
