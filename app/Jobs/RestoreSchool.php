<?php

namespace App\Jobs;

use App\Core\Audit\AuditLogger;
use App\Models\InstitutionArchive;
use App\Modules\Platform\Archive\SchoolArchiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Brings a deleted school back from its backup file, in the background. */
class RestoreSchool implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $archiveId, public ?string $slug, public ?int $userId) {}

    public function handle(SchoolArchiver $archiver, AuditLogger $audit): void
    {
        $archive = InstitutionArchive::query()->find($this->archiveId);
        if (! $archive) {
            return;
        }
        $archive->forceFill(['restore_status' => 'running', 'restore_error' => null])->save();
        try {
            $inst = $archiver->restore($archive, $this->slug, $this->userId);
            $archive->forceFill(['restore_status' => 'done', 'restore_slug' => $inst->slug])->save();
            $audit->log('institution_restored', $inst, "Restored {$inst->name} from backup #{$archive->id}. Everyone signs in with their old password.", null, null, $inst->id, $this->userId);
        } catch (\Throwable $e) {
            $archive->forceFill(['restore_status' => 'failed', 'restore_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }
}
