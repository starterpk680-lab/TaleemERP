<?php

namespace App\Console\Commands;

use App\Core\Backup\BackupService;
use App\Core\Backup\OffsiteCopy;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'taleem:backup {--keep=14 : Number of backups to keep} {--connection= : Database connection (default: main; "logs" for the logs database)} {--kind=regular : regular (nightly / manual) or update (made before an update, kept separately)} {--offsite : Also email the encrypted off-server copy, when set up}';

    protected $description = 'Write a compressed SQL backup of the main database to storage/app/backups';

    public function handle(BackupService $backups, OffsiteCopy $offsite): int
    {
        @set_time_limit(0);
        $kind = $this->option('kind') === BackupService::UPDATE ? BackupService::UPDATE : BackupService::REGULAR;
        $result = $backups->create($this->option('connection') ?: null, $kind);
        $removed = $backups->prune((int) $this->option('keep'), $kind);
        $this->info(sprintf('Backup %s written: %d tables, %d rows, %s KB. %d old backup(s) removed.',
            $result['file'], $result['tables'], $result['rows'], number_format($result['bytes'] / 1024, 1), $removed));

        if ($this->option('offsite') && $offsite->configured()) {
            $sent = $offsite->send($result['file']);
            $sent['ok'] ? $this->info('Off-server copy: '.$sent['message']) : $this->warn('Off-server copy: '.$sent['message']);
        }

        return self::SUCCESS;
    }
}
