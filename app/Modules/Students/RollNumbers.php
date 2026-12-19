<?php

namespace App\Modules\Students;

use App\Models\Students\StudentEnrollment;

/** Next roll number in a section for a session (call inside a transaction). */
class RollNumbers
{
    public function next(int $sessionId, int $sectionId): int
    {
        $max = StudentEnrollment::query()->where('session_id', $sessionId)->where('section_id', $sectionId)->lockForUpdate()->max('roll_no');

        return ((int) $max) + 1;
    }

    public function taken(int $sessionId, int $sectionId, int $rollNo, ?int $ignoreEnrollmentId = null): bool
    {
        return StudentEnrollment::query()->where('session_id', $sessionId)->where('section_id', $sectionId)->where('roll_no', $rollNo)
            ->when($ignoreEnrollmentId, fn ($q) => $q->whereKeyNot($ignoreEnrollmentId))->exists();
    }
}
