<?php

namespace App\Modules\Marketing;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Modules\Communication\MessagingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Marketing by SMS. The platform has no SIM of its own: the Super Admin chooses one school account
 * whose phone is his own (Marketing → Settings), and its SMS queue sends them, with that phone's
 * pace, sending hours and delivery reports.
 *
 * Texting people who did not agree is against the rules of the PTA and gets a SIM blocked, so only
 * schools marked "they agreed" are texted, few a day. A "no" is answered by SMS to the phone,
 * which the website cannot read: the Super Admin sets the stage himself.
 */
class OutreachSms
{
    public function __construct(private TenantContext $tenant, private MessagingService $sms) {}

    /**
     * School accounts that could send: those with a working SMS connection.
     *
     * @return Collection<int, array{id: int, name: string, via: string, ready: bool}>
     */
    public function senders(): Collection
    {
        $providers = MessageProvider::query()->withoutGlobalScopes()->where('is_active', true)->whereIn('driver', ['http', 'android_gateway', 'taleem_phone'])->orderBy('id')->get()->keyBy('institution_id');
        $phones = SmsPhone::query()->withoutGlobalScopes()->whereIn('provider_id', $providers->pluck('id'))->get()->groupBy('provider_id');

        return Institution::query()->whereIn('id', $providers->keys())->orderBy('name')->get()->filter(fn ($i) => $i->isActive())
            ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'via' => $providers[$i->id]->name,
                'ready' => $providers[$i->id]->driver !== 'taleem_phone' || ($phones[$providers[$i->id]->id] ?? collect())->contains(fn ($p) => ! $p->paused && $p->reachable())])->values();
    }

    public function sender(mixed $id): ?Institution
    {
        return $id && $this->senders()->contains('id', (int) $id) ? Institution::query()->find((int) $id) : null;
    }

    /** Hands one SMS to the phone. The status follows with sync(). */
    public function deliver(MarketingMessage $m, ?Institution $sender): bool
    {
        $p = $m->prospect;
        $error = null;
        $id = null;
        if (! $sender) {
            $error = 'No phone is chosen for SMS, or its connection is off. See Marketing → Settings.';
        } else {
            try {
                $batch = $this->tenant->runAs($sender, fn () => $this->sms->queue("Marketing: {$p->school_name}", 'sms',
                    [['to' => $p->sms_to, 'name' => $p->contact_name ?: $p->school_name, 'type' => 'custom', 'body' => $m->body]], null, 'marketing'));
                // By its batch alone: a queue that runs in-line has reset the school context by now.
                $id = Message::query()->withoutGlobalScopes()->where('institution_id', $sender->id)->where('batch_id', $batch->id)->value('id');
            } catch (ValidationException $e) {
                $error = $e->getMessage();
            }
        }
        if (! $id) {
            $this->failed($m, $error ?? 'The SMS could not be queued.');

            return false;
        }
        $m->forceFill(['status' => 'handed', 'sms_id' => $id, 'sent_at' => now(), 'error' => null])->save();
        $this->contacted($p);

        return true;
    }

    /** What became of the SMS that the phone has. */
    public function sync(?MarketingProspect $only = null): void
    {
        $open = MarketingMessage::query()->with('prospect')->where('channel', 'sms')->whereNotNull('sms_id')
            ->where(fn ($q) => $q->where('status', 'handed')->orWhere(fn ($w) => $w->where('status', 'sent')->where('sent_at', '>', now()->subDays(3))))
            ->when($only, fn ($q) => $q->where('prospect_id', $only->id))->limit(500)->get();
        if ($open->isEmpty()) {
            return;
        }
        $sms = Message::query()->withoutGlobalScopes()->whereIn('id', $open->pluck('sms_id'))->get(['id', 'status', 'error', 'sent_at'])->keyBy('id');
        foreach ($open as $m) {
            $s = $sms[$m->sms_id] ?? null;
            match (true) {
                ! $s, $s->status === 'failed' => $this->failed($m, $s?->error ?: 'The phone could not send it.'),
                $s->status === 'expired' => $this->failed($m, 'Not sent: the phone was off or without internet for a day.'),
                in_array($s->status, ['sent', 'delivered'], true) && $s->status !== $m->status => $m->forceFill(['status' => $s->status, 'sent_at' => $s->sent_at ?? $m->sent_at])->save(),
                default => null,
            };
        }
    }

    public function contacted(MarketingProspect $p): void
    {
        $p->forceFill(['last_contacted_at' => now(), 'status' => in_array($p->status, ['new', 'queued'], true) ? 'contacted' : $p->status])->save();
    }

    /** Not sent: the school is "not contacted" again, unless something else reached it. */
    private function failed(MarketingMessage $m, string $error): void
    {
        $m->forceFill(['status' => 'failed', 'error' => Str::limit($error, 480)])->save();
        $p = $m->prospect;
        if (in_array($p->status, ['queued', 'contacted'], true) && ! $p->messages()->where('direction', 'out')->whereIn('status', ['sent', 'delivered', 'handed', 'manual', 'queued'])->exists()) {
            $p->forceFill(['status' => 'new', 'last_contacted_at' => null])->save();
        }
    }
}
