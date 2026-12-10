<?php

namespace App\Modules\Communication;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Communication\MessageTemplate;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Automatic SMS (absence alerts, monthly fee reminders). Silent no-op unless SMS is switched on and a gateway is active. */
class AutoMessages
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private MessagingService $messaging, private AudienceResolver $audience) {}

    public function enabled(): bool
    {
        $inst = $this->tenant->require();

        return $inst->hasModule('communication') && (bool) $this->settings->get($inst, 'notifications.sms_enabled', false) && $this->messaging->activeSms() !== null;
    }

    private function template(string $key): ?string
    {
        $t = MessageTemplate::forKey($key);
        $lang = $this->settings->get($this->tenant->require(), 'notifications.sms_language', 'en');

        return ($lang === 'ur' ? ($t?->body_ur ?: $t?->body_en) : ($t?->body_en ?: $t?->body_ur)) ?: null;
    }

    /** @param list<int> $studentIds */
    public function absence(array $studentIds, ?User $by = null): int
    {
        if (! $this->enabled() || ! ($tpl = $this->template('absent_alert'))) {
            return 0;
        }
        $ids = collect($studentIds)->map(fn ($i) => (int) $i)->all();
        $rows = $this->audience->resolve(['type' => 'parents'])->filter(fn ($r) => in_array($r['student_id'], $ids, true));

        return $this->send('Absence alert '.now()->format('d M'), 'absent_alert', $rows, $tpl, $by);
    }

    public function feeReminders(?User $by = null): int
    {
        if (! $this->enabled() || ! $this->settings->get($this->tenant->require(), 'notifications.fee_reminders', true) || ! ($tpl = $this->template('fee_reminder'))) {
            return 0;
        }
        $rows = $this->audience->resolve(['type' => 'defaulters', 'overdue_only' => true, 'min_due' => 1, 'one_per_phone' => true]);

        return $this->send('Fee reminder '.now()->format('M Y'), 'fee_reminder', $rows, $tpl, $by);
    }

    private function send(string $title, string $source, Collection $rows, string $tpl, ?User $by): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }
        try {
            $batch = $this->messaging->queue($title, 'sms', $rows->map(fn ($r) => $r + ['body' => MessagingService::render($tpl, $r['vars'])])->values()->all(), $by, $source);
        } catch (ValidationException) {
            return 0;
        }

        return $batch->total;
    }

    public static function studentName(int $id): ?string
    {
        return Student::query()->withoutGlobalScope('branch')->whereKey($id)->value('name');
    }
}
