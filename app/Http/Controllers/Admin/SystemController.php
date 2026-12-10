<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Backup\BackupService;
use App\Core\Monitoring\SystemStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemController extends Controller
{
    public function index(SystemStatus $status, BackupService $backups): Response
    {
        return Inertia::render('admin/system', [
            'checks' => $status->checks(),
            'backups' => $backups->list(),
            'errors' => $status->recentErrors(),
            'slow' => Cache::get('perf:slow', []),
            'app' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'release' => trim((string) @file_get_contents(base_path('REVISION'))) ?: null,
                'timezone' => config('app.timezone'),
                'mail' => config('mail.default'),
                'health_configured' => (string) config('taleem.health_token') !== '',
            ],
        ]);
    }

    public function backup(BackupService $backups): RedirectResponse
    {
        @set_time_limit(0);
        $result = $backups->create();
        $backups->prune((int) config('taleem.backup_keep', 14));
        $this->audit('backup.created', $result['file']);

        return back()->with('success', "Backup {$result['file']} created ({$result['rows']} rows).");
    }

    public function download(string $file, BackupService $backups): BinaryFileResponse
    {
        try {
            $path = $backups->path($file);
        } catch (RuntimeException) {
            abort(404);
        }
        $this->audit('backup.downloaded', $file);

        return response()->download($path, $file, ['Content-Type' => 'application/gzip']);
    }

    private function audit(string $action, string $file): void
    {
        app(AuditLogger::class)->log($action, null, "Database backup {$file}", userId: auth()->id());
    }
}
