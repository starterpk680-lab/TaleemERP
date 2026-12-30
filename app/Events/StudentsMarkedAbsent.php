<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when students are marked absent on the day itself and the institution
 * has "notify parents of absence" on. Handled by SendAbsenceAlerts (SMS, when a
 * gateway is active and SMS is switched on in Settings → Notifications).
 */
class StudentsMarkedAbsent
{
    use Dispatchable;

    /** @param  list<int>  $studentIds */
    public function __construct(public int $institutionId, public int $sheetId, public array $studentIds) {}
}
