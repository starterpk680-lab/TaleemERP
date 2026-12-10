<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when students are marked absent on the day itself and the institution
 * has "notify parents of absence" on. Nothing listens yet: the SMS/WhatsApp
 * sender is added with the Communication module (Phase 10).
 */
class StudentsMarkedAbsent
{
    use Dispatchable;

    /** @param  list<int>  $studentIds */
    public function __construct(public int $institutionId, public int $sheetId, public array $studentIds) {}
}
