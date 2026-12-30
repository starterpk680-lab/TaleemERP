<?php

namespace App\Http\Controllers;

use App\Core\Monitoring\SystemStatus;
use Illuminate\Http\JsonResponse;

/** Token-protected health check for an external uptime monitor (e.g. UptimeRobot keyword check on "ok"). */
class HealthController extends Controller
{
    public function __invoke(string $token, SystemStatus $status): JsonResponse
    {
        $expected = (string) config('taleem.health_token');
        abort_if($expected === '' || ! hash_equals($expected, $token), 404);
        $checks = $status->checks();
        $ok = $status->healthy($checks);

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'database' => $checks['database']['ok'],
            'scheduler' => $checks['scheduler']['ok'],
            'queue' => $checks['queue']['ok'],
            'backup' => $checks['backup']['ok'],
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
