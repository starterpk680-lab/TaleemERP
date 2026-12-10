<?php

namespace App\Console\Commands;

use App\Core\Backup\BackupService;
use Illuminate\Console\Command;

class RestoreDatabase extends Command
{
    protected $signature = 'taleem:restore {file? : Backup file name (see taleem:restore --list)} {--list : List available backups} {--force : Skip the confirmation} {--connection= : Database connection to restore into (default: main)}';

    protected $description = 'Restore the main database from a taleem:backup file (replaces current data)';

    public function handle(BackupService $backups): int
    {
        $list = $backups->list();
        if ($this->option('list') || ! $this->argument('file')) {
            $this->table(['File', 'Size (KB)', 'Created'], array_map(fn ($b) => [$b['file'], number_format($b['bytes'] / 1024, 1), $b['at']], $list));

            return self::SUCCESS;
        }
        $file = (string) $this->argument('file');
        $backups->path($file); // validates the name and existence
        if (! $this->option('force') && ! $this->confirm("This REPLACES all current data with {$file}. Take a fresh backup first. Continue?")) {
            $this->warn('Restore cancelled.');

            return self::FAILURE;
        }
        @set_time_limit(0);
        $count = $backups->restore($file, $this->option('connection') ?: null);
        $this->info("Restored {$file} ({$count} statements). Run php artisan optimize:clear afterwards.");

        return self::SUCCESS;
    }
}
