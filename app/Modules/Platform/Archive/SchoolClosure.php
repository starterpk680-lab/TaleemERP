<?php

namespace App\Modules\Platform\Archive;

use App\Core\Audit\AuditLogger;
use App\Jobs\ArchiveSchool;
use App\Jobs\PurgeSchool;
use App\Models\Communication\Message;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Close → (90 days) → delete permanently, with a backup made first. Reopen any time while closed.
 * "Erase on request" deletes at once and keeps no backup (for a school that asks for its data to go).
 */
class SchoolClosure
{
    public const GRACE_DAYS = 90;

    public function __construct(private AuditLogger $audit) {}

    public function close(Institution $inst, string $reason, User $by, bool $backup = true): void
    {
        DB::transaction(function () use ($inst, $reason, $by) {
            $inst->forceFill([
                'status_before_close' => $inst->status, 'status' => Institution::STATUS_CLOSED, 'closed_at' => now(),
                'purge_after' => now()->addDays(self::GRACE_DAYS), 'close_reason' => $reason, 'closed_by' => $by->id,
            ])->save();
            $userIds = DB::table('users')->where('institution_id', $inst->id)->pluck('id');
            // Sign everyone out of the app; stop SMS waiting to go out.
            DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $userIds)->delete();
            Message::query()->withoutGlobalScopes()->where('institution_id', $inst->id)->where('status', 'queued')->update(['status' => 'failed', 'error' => 'The school was closed.']);
            SmsPhone::query()->withoutGlobalScopes()->where('institution_id', $inst->id)->update(['push_token' => null]);
        });
        Cache::flush();
        $this->audit->log('institution_closed', $inst, "Closed {$inst->name}. Deleted permanently on ".$inst->purge_after->format('d M Y').' unless reopened. Reason: '.$reason, null, null, $inst->id, $by->id);
        if ($backup) {
            ArchiveSchool::dispatch($inst->id, 'closed', $by->id);
        }
    }

    public function reopen(Institution $inst, User $by): void
    {
        $inst->forceFill([
            'status' => $inst->status_before_close ?: Institution::STATUS_ACTIVE, 'closed_at' => null, 'purge_after' => null,
            'close_reason' => null, 'closed_by' => null, 'status_before_close' => null,
        ])->save();
        Cache::flush();
        $this->audit->log('institution_reopened', $inst, "Reopened {$inst->name}.", null, null, $inst->id, $by->id);
    }

    /** Delete permanently now (a backup is made first unless $erase). */
    public function deleteNow(Institution $inst, User $by, bool $erase = false): void
    {
        if (! $inst->isClosed()) {
            // The deletion makes its own backup (or none when erasing), so none is made here.
            $this->close($inst, $erase ? 'Erase on the school\'s request' : 'Deleted by super admin', $by, false);
        }
        $this->audit->log($erase ? 'institution_erase_requested' : 'institution_delete_requested', $inst, ($erase ? 'Erase (no backup kept) of ' : 'Permanent deletion of ').$inst->name.' started.', null, null, $inst->id, $by->id);
        PurgeSchool::dispatch($inst->id, $by->id, $erase);
    }

    /** Daily: closed schools whose 90 days are over. */
    public static function purgeDue(): int
    {
        $ids = Institution::query()->where('status', Institution::STATUS_CLOSED)->whereNotNull('purge_after')->where('purge_after', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            PurgeSchool::dispatch($id, null, false);
        }

        return $ids->count();
    }
}
