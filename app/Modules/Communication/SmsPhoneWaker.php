<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;

use function Illuminate\Support\defer;

/**
 * Wakes the school's SMS phone when there is something to send.
 *
 * In "battery saver" mode the TaleemERP SMS app sleeps. When SMS is queued for it,
 * a silent high-priority Firebase message wakes it (the same way WhatsApp is woken
 * for a new message); it sends what is waiting and sleeps again. The wake-up goes
 * out after the web response, at most once every 20 seconds per phone.
 */
class SmsPhoneWaker
{
    /** Providers already scheduled for a wake-up in this request. */
    private array $scheduled = [];

    public function __construct(private PushService $push) {}

    public function available(): bool
    {
        return $this->push->configured();
    }

    /** Schedules a wake-up for the provider's sleeping phones; returns how many will be woken. */
    public function wake(int $providerId, bool $now = false): int
    {
        if (! $this->available() || isset($this->scheduled[$providerId])) {
            return 0;
        }
        if (MessageProvider::query()->find($providerId)?->quietUntil()) {
            return 0; // outside sending hours: the minute sweep wakes the phone when they start
        }
        $phones = SmsPhone::query()->where('provider_id', $providerId)->where('paused', false)->whereNotNull('push_token')
            ->where(fn ($q) => $q->whereNull('woken_at')->orWhere('woken_at', '<', now()->subSeconds(20)))->get();
        if ($phones->isEmpty()) {
            return 0;
        }
        $this->scheduled[$providerId] = true;
        SmsPhone::query()->whereKey($phones->modelKeys())->update(['woken_at' => now()]);
        $tokens = $phones->pluck('push_token')->all();
        $send = function () use ($tokens, $providerId) {
            unset($this->scheduled[$providerId]);
            $r = $this->push->sendData($tokens, ['type' => 'sms_wake']);
            if ($r['gone']) {
                SmsPhone::query()->withoutGlobalScopes()->whereIn('push_token', $r['gone'])->update(['push_token' => null]);
            }
        };
        $now ? $send() : defer($send);

        return $phones->count();
    }

    /** Every minute: wake phones that still have SMS waiting (a missed or unanswered wake-up is retried every 2 minutes). */
    public function sweep(): int
    {
        if (! $this->available()) {
            return 0;
        }
        $ids = SmsPhone::query()->withoutGlobalScopes()->whereNotNull('push_token')->where('paused', false)
            ->where(fn ($q) => $q->whereNull('woken_at')->orWhere('woken_at', '<', now()->subMinutes(2)))
            ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinute()))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('messages')->whereColumn('messages.provider_id', 'sms_phones.provider_id')->where('messages.status', 'queued'))
            ->get(['id', 'provider_id', 'push_token']);
        $quiet = MessageProvider::query()->withoutGlobalScopes()->whereIn('id', $ids->pluck('provider_id')->unique())->get()
            ->filter(fn (MessageProvider $p) => $p->quietUntil() !== null)->modelKeys();
        $ids = $ids->reject(fn ($ph) => in_array($ph->provider_id, $quiet, true));
        if ($ids->isEmpty()) {
            return 0;
        }
        SmsPhone::query()->withoutGlobalScopes()->whereKey($ids->pluck('id'))->update(['woken_at' => now()]);
        $r = $this->push->sendData($ids->pluck('push_token')->all(), ['type' => 'sms_wake']);
        if ($r['gone']) {
            SmsPhone::query()->withoutGlobalScopes()->whereIn('push_token', $r['gone'])->update(['push_token' => null]);
        }

        return $r['sent'];
    }
}
