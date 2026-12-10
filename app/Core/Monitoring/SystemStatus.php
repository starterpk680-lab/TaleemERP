<?php

namespace App\Core\Monitoring;

use App\Core\Backup\BackupService;
use App\Core\Push\PushService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Collects the operational health of the installation for the Super Admin status page and the health check. */
class SystemStatus
{
    public function __construct(private BackupService $backups) {}

    /** @return array<string, mixed> */
    public function checks(): array
    {
        $db = $this->database();
        $beat = Cache::get('scheduler:heartbeat');
        $beatAge = $beat ? (int) CarbonImmutable::parse($beat)->diffInSeconds(now(), true) : null;
        $pending = $failed = null;
        try {
            $queue = config('queue.connections.database');
            $pending = DB::connection($queue['connection'] ?? null)->table($queue['table'] ?? 'jobs')->count();
            $failed = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table', 'failed_jobs'))->count();
        } catch (Throwable) {
        }
        $backups = $this->backups->list();
        $last = $backups[0] ?? null;
        $lastAge = $last ? (int) CarbonImmutable::parse($last['at'])->diffInHours(now(), true) : null;

        return [
            'database' => $db,
            'scheduler' => ['ok' => $beatAge !== null && $beatAge < 600, 'last_run' => $beat, 'age_seconds' => $beatAge],
            'queue' => ['ok' => $pending !== null && $pending < 500 && ($failed ?? 0) < 50, 'pending' => $pending, 'failed' => $failed],
            'backup' => ['ok' => $lastAge !== null && $lastAge <= 36, 'last' => $last, 'count' => count($backups), 'age_hours' => $lastAge],
            'storage' => $this->storage(),
            'push' => (function () {
                $p = app(PushService::class)->stats();

                return ['ok' => $p['configured'] && $p['waiting'] < 200, ...$p];
            })(),
        ];
    }

    public function healthy(array $checks): bool
    {
        return $checks['database']['ok'] && $checks['scheduler']['ok'] && $checks['queue']['ok'];
    }

    /** @return array{ok: bool, latency_ms: ?float, error: ?string} */
    private function database(): array
    {
        try {
            $t = microtime(true);
            DB::select('select 1');

            return ['ok' => true, 'latency_ms' => round((microtime(true) - $t) * 1000, 1), 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'latency_ms' => null, 'error' => 'Database unreachable'];
        }
    }

    /** @return array{ok: bool, free_mb: ?int, used_mb: int} */
    private function storage(): array
    {
        $free = @disk_free_space(storage_path());
        $used = 0;
        foreach (['app', 'logs'] as $dir) {
            $it = @new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(storage_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it ?: [] as $f) {
                $used += $f->isFile() ? $f->getSize() : 0;
            }
        }

        return ['ok' => $free === false || $free > 500 * 1024 * 1024, 'free_mb' => $free === false ? null : (int) ($free / 1048576), 'used_mb' => (int) ($used / 1048576)];
    }

    /** Last error lines from today's/latest Laravel log (messages only, no stack traces). */
    public function recentErrors(int $limit = 15): array
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        if ($files === []) {
            return [];
        }
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $fh = @fopen($files[0], 'rb');
        if (! $fh) {
            return [];
        }
        $size = filesize($files[0]);
        fseek($fh, max(0, $size - 512 * 1024));
        $chunk = (string) stream_get_contents($fh);
        fclose($fh);
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T][\d:]+)[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.{0,240})/m', $chunk, $m, PREG_SET_ORDER);

        return array_reverse(array_map(fn ($x) => ['at' => $x[1], 'level' => $x[2], 'message' => $x[3]], array_slice($m, -$limit)));
    }
}
