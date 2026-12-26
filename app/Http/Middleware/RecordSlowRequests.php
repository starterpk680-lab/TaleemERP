<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Remembers the slowest recent requests (over 1.5 s) with their database time,
 * so Admin → System status can show where time goes on the live server.
 * Adds a Server-Timing header too (visible in the browser's developer tools).
 */
class RecordSlowRequests
{
    private const THRESHOLD_MS = 1500;

    private const KEEP = 25;

    public function handle(Request $request, Closure $next): Response
    {
        $queries = 0;
        $dbMs = 0.0;
        $slowest = null;
        Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$queries, &$dbMs, &$slowest) {
            $queries++;
            $dbMs += $q->time;
            // The slowest query (its first query on a connection includes opening that connection).
            if ($slowest === null || $q->time > $slowest['ms']) {
                $slowest = ['ms' => (int) $q->time, 'connection' => $q->connectionName, 'sql' => mb_substr(preg_replace('/\s+/', ' ', $q->sql), 0, 90)];
            }
        });

        $response = $next($request);

        $start = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $totalMs = (microtime(true) - (float) $start) * 1000;
        $response->headers->set('Server-Timing', sprintf('app;dur=%.0f, db;dur=%.0f;desc="%d queries"', $totalMs, $dbMs, $queries));

        if ($totalMs >= self::THRESHOLD_MS) {
            try {
                $list = Cache::get('perf:slow', []);
                array_unshift($list, [
                    'at' => now()->toIso8601String(),
                    'method' => $request->method(),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'status' => $response->getStatusCode(),
                    'ms' => (int) $totalMs,
                    'db_ms' => (int) $dbMs,
                    'queries' => $queries,
                    'slowest' => $slowest,
                ]);
                Cache::forever('perf:slow', array_slice($list, 0, self::KEEP));
            } catch (Throwable) {
                // Monitoring must never break a request.
            }
        }

        return $response;
    }
}
