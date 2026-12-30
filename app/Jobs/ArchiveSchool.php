<?php

namespace App\Jobs;

use App\Models\Institution;
use App\Modules\Platform\Archive\SchoolArchiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Makes a school's backup file in the background (big schools take a while). */
class ArchiveSchool implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $institutionId, public string $kind, public ?int $userId) {}

    public function handle(SchoolArchiver $archiver): void
    {
        $inst = Institution::withTrashed()->find($this->institutionId);
        if ($inst) {
            $archiver->export($inst, $this->kind, $this->userId);
        }
    }
}
