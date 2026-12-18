<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Backup\BackupService;
use App\Core\Backup\OffsiteCopy;
use App\Core\Monitoring\SystemStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemController extends Controller
{
    public function index(SystemStatus $status, BackupService $backups, OffsiteCopy $offsite): Response
    {
        return Inertia::render('admin/system', [
            'checks' => $status->checks(),
            'backups' => $backups->list(),
            // The zip password itself is never sent to the browser.
            'offsite' => [
                'email' => $offsite->email(),
                'configured' => $offsite->configured(),
                'last' => $offsite->last(),
                'max_mb' => (int) config('taleem.backup_email_max_mb', 15),
                'min_password' => OffsiteCopy::MIN_PASSWORD,
            ],
            'logErrors' => $status->recentErrors(), // not "errors": that name is Inertia's form validation messages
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

        $this->toast("Backup {$result['file']} created ({$result['rows']} rows).");

        return back();
    }

    public function saveOffsite(Request $request, OffsiteCopy $offsite): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            // Required the first time; leave empty later to keep the current password.
            'password' => [$offsite->password() === null ? 'required' : 'nullable', 'string', 'min:'.OffsiteCopy::MIN_PASSWORD, 'max:64'],
        ], [
            'password.required' => 'Choose a backup password. You will need it to open the copies.',
            'password.min' => 'The backup password must be at least '.OffsiteCopy::MIN_PASSWORD.' characters.',
        ]);
        $offsite->configure($data['email'], $data['password'] ?? null);
        app(AuditLogger::class)->log('backup.offsite_set', null, 'Off-server backup copy set to '.$data['email'].(isset($data['password']) ? ' (password changed)' : ''), userId: auth()->id());

        $this->toast('Saved. A copy will be emailed every night after the backup. Use “Send a copy now” to check it arrives.');

        return back();
    }

    public function sendOffsite(BackupService $backups, OffsiteCopy $offsite): RedirectResponse
    {
        abort_unless($offsite->configured(), 422, 'Set up the off-server copy first.');
        @set_time_limit(0);
        // A fresh backup of the main database, so the copy is today's data.
        $file = $backups->create()['file'];
        $backups->prune((int) config('taleem.backup_keep', 14));
        $result = $offsite->send($file);
        app(AuditLogger::class)->log('backup.offsite_sent', null, "Off-server copy of {$file}: ".($result['ok'] ? 'sent' : 'not sent'), userId: auth()->id());

        $this->toast($result['message'], $result['ok'] ? 'success' : 'error');

        return back();
    }

    public function disableOffsite(OffsiteCopy $offsite): RedirectResponse
    {
        $offsite->disable();
        app(AuditLogger::class)->log('backup.offsite_removed', null, 'Off-server backup copy switched off', userId: auth()->id());

        $this->toast('Off-server copy switched off. Backups stay on the server only.');

        return back();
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
