<?php

namespace App\Console\Commands;

use App\Core\Backup\BackupService;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'taleem:backup {--keep=14 : Number of backups to keep} {--connection= : Database connection (default: main; "logs" for the logs database)}';

    protected $description = 'Write a compressed SQL backup of the main database to storage/app/backups';

    public function handle(BackupService $backups): int
    {
        @set_time_limit(0);
        $result = $backups->create($this->option('connection') ?: null);
        $removed = $backups->prune((int) $this->option('keep'));
        $this->info(sprintf('Backup %s written: %d tables, %d rows, %s KB. %d old backup(s) removed.',
            $result['file'], $result['tables'], $result['rows'], number_format($result['bytes'] / 1024, 1), $removed));

        return self::SUCCESS;
    }
}
