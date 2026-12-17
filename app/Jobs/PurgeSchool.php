<?php

namespace App\Jobs;

use App\Core\Audit\AuditLogger;
use App\Models\Institution;
use App\Models\InstitutionArchive;
use App\Modules\Platform\Archive\SchoolArchiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Deletes a closed school permanently. Unless erasing on request, it first makes a fresh backup
 * and checks it; if the backup fails, nothing is deleted.
 */
class PurgeSchool implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $institutionId, public ?int $userId, public bool $erase = false) {}

    public function handle(SchoolArchiver $archiver, AuditLogger $audit): void
    {
        $inst = Institution::withTrashed()->find($this->institutionId);
        if (! $inst || ! $inst->isClosed()) {
            return; // reopened meanwhile
        }
        $archive = null;
        if (! $this->erase) {
            try {
                $archive = $archiver->export($inst, 'deleted', $this->userId);
            } catch (\Throwable $e) {
                Log::error('School not deleted: its backup failed', ['institution' => $inst->id, 'error' => $e->getMessage()]);
                $audit->log('institution_delete_failed', $inst, "{$inst->name} was NOT deleted because its backup could not be made: ".$e->getMessage(), null, null, null, $this->userId);

                return;
            }
        }
        $name = $inst->name;
        $id = $inst->id;
        $counts = $archiver->purge($inst);
        if ($this->erase) {
            // Erase on request: no copy of the school's data is kept anywhere.
            foreach (InstitutionArchive::query()->where('original_institution_id', $id)->get() as $a) {
                if ($a->path() && is_file($a->path())) {
                    @unlink($a->path());
                }
                $a->delete();
            }
        }
        $audit->log($this->erase ? 'institution_erased' : 'institution_deleted', null,
            ($this->erase ? "Erased {$name} (#{$id}) on request; no backup kept. " : "Deleted {$name} (#{$id}) permanently; backup #{$archive?->id} kept. ").array_sum($counts).' rows removed.',
            null, null, null, $this->userId);
    }
}
