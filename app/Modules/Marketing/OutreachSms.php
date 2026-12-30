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
 * Marketing by SMS, through the Super Admin's own phone, connected in Marketing → Settings.
 *
 * That phone belongs to the platform's own account (Institution::PLATFORM_SLUG), which no list
 * shows and nobody signs in to. The phones of schools are never offered, listed or used here,
 * and no school sees this one.
 *
 * Texting people who did not agree is against the rules of the PTA and gets a SIM blocked, so only
 * schools marked "they agreed" are texted, few a day. A "no" is answered by SMS to the phone,
 * which the website cannot read: the Super Admin sets the stage himself.
 */
class OutreachSms
{
    public function __construct(private TenantContext $tenant, private MessagingService $sms) {}

    /** The platform's own account; made when the first phone is connected. */
    public function account(bool $make = false): ?Institution
    {
        $found = Institution::withPlatform()->where('slug', Institution::PLATFORM_SLUG)->first();

        return $found ?? ($make ? Institution::query()->create(['slug' => Institution::PLATFORM_SLUG, 'name' => config('app.name').' Marketing', 'type' => 'institute', 'status' => Institution::STATUS_ACTIVE]) : null);
    }

    /** Its SMS connection, for pairing a phone. */
    public function connection(): MessageProvider
    {
        return $this->tenant->runAs($this->account(true), fn () => MessageProvider::query()->where('driver', 'taleem_phone')->first()
            ?? MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'Marketing phone', 'config' => [], 'is_active' => true]));
    }

    /** @return Collection<int, SmsPhone> only the platform's own */
    public function phones(): Collection
    {
        $account = $this->account();

        return $account ? $this->tenant->runAs($account, fn () => SmsPhone::query()->orderBy('id')->get()) : collect();
    }

    /** A phone is connected and not paused. */
    public function ready(): bool
    {
        return $this->phones()->contains(fn (SmsPhone $p) => ! $p->paused);
    }

    /** One SMS to any number, to try the phone. */
    public function test(string $to): void
    {
        $this->tenant->runAs($this->account(true), fn () => $this->sms->queue('Test', 'sms', [['to' => $to, 'type' => 'custom', 'body' => 'Test message from '.config('app.name').' Marketing.']], null, 'marketing'));
    }

    /** Hands one SMS to the phone. The status follows with sync(). */
    public function deliver(MarketingMessage $m): bool
    {
        $p = $m->prospect;
        $error = null;
        $id = null;
        if (! $this->ready()) {
            $error = 'Your phone is not connected. See Marketing → Settings → SMS.';
        } else {
            try {
                $account = $this->account();
                $batch = $this->tenant->runAs($account, fn () => $this->sms->queue("Marketing: {$p->school_name}", 'sms',
                    [['to' => $p->sms_to, 'name' => $p->contact_name ?: $p->school_name, 'type' => 'custom', 'body' => $m->body]], null, 'marketing'));
                // By its batch alone: a queue that runs in-line has reset the school context by now.
                $id = Message::query()->withoutGlobalScopes()->where('institution_id', $account->id)->where('batch_id', $batch->id)->value('id');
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
