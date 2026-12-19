<?php

namespace App\Listeners;

use App\Core\Tenancy\TenantContext;
use App\Events\StudentsMarkedAbsent;
use App\Models\Institution;
use App\Modules\Communication\AutoMessages;

/** SMS to parents when a child is marked absent on the day (Settings → Attendance + SMS switched on). */
class SendAbsenceAlerts
{
    public function handle(StudentsMarkedAbsent $event): void
    {
        $institution = Institution::query()->find($event->institutionId);
        if (! $institution) {
            return;
        }
        app(TenantContext::class)->runAs($institution, fn () => app(AutoMessages::class)->absence($event->studentIds, auth()->user()));
    }
}
