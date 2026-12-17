<?php

namespace App\Core\Records;

use App\Core\Audit\AuditLogger;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Record locking (school admin only): for each kind of record, whether it can
 * be changed after saving.
 *
 *   open      always editable
 *   same_day  editable on the day it was saved, read-only from the next day
 *   on_save   read-only once saved (after a short grace for typos: GRACE_MINUTES)
 *
 * A locked record can still be corrected by the owner and anyone with "Correct locked records"
 * (principal by default), always with a reason, which goes to the audit log.
 */
class RecordLock
{
    public const TYPES = [
        'student_attendance' => 'Student attendance',
        'staff_attendance' => 'Staff attendance',
        'exam_marks' => 'Exam marks (before results are published)',
        'homework' => 'Homework',
        'diary' => 'Diary',
    ];

    public const MODES = [
        'open' => 'Always editable',
        'same_day' => 'Editable the same day only',
        'on_save' => 'Read-only after saving',
    ];

    public const GRACE_MINUTES = 10;

    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    public function mode(string $type): string
    {
        return (string) $this->settings->get($this->tenant->require(), "locking.{$type}", 'open');
    }

    /** Is a record saved at $savedAt read-only now? A record never saved is not. */
    public function isLocked(string $type, ?\DateTimeInterface $savedAt): bool
    {
        if ($savedAt === null) {
            return false;
        }

        return match ($this->mode($type)) {
            'same_day' => LocalDate::of($savedAt)->lt(LocalDate::today()),
            'on_save' => now()->diffInMinutes($savedAt, true) >= self::GRACE_MINUTES,
            default => false,
        };
    }

    public function canOverride(User $user, string $type): bool
    {
        return $user->is_owner || $user->hasPermission('records.edit_locked')
            || (in_array($type, ['student_attendance', 'staff_attendance'], true) && $user->hasPermission('attendance.edit_locked'));
    }

    /**
     * Stops a change to a locked record unless the user may correct locked records and gave a
     * reason (logged). Returns true when this was such a correction.
     */
    public function guard(string $type, ?\DateTimeInterface $savedAt, User $by, ?string $reason, ?Model $record = null, string $what = ''): bool
    {
        if (! $this->isLocked($type, $savedAt)) {
            return false;
        }
        $label = mb_strtolower(self::TYPES[$type]);
        if (! $this->canOverride($by, $type)) {
            throw ValidationException::withMessages(['locked' => ucfirst($label).' is read-only after saving'.($this->mode($type) === 'same_day' ? ' (it could be changed only on the day it was saved)' : '').'. Ask the principal or the school admin to correct it.']);
        }
        if (mb_strlen(trim((string) $reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'This record is locked. Write why it is being changed (at least 5 letters). It is kept in the audit log.']);
        }
        app(AuditLogger::class)->log('record.locked_edit', $record, trim(ucfirst($label).' changed after locking'.($what !== '' ? ": {$what}" : '').'. Reason: '.trim((string) $reason)),
            null, null, $this->tenant->require()->id, $by->id);

        return true;
    }

    /** For pages: the rule and whether this user may correct locked records. @return array{mode: string, grace: int, can_override: bool} */
    public function info(string $type, User $user): array
    {
        return ['mode' => $this->mode($type), 'grace' => self::GRACE_MINUTES, 'can_override' => $this->canOverride($user, $type)];
    }
}
