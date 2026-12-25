<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
    /** Shortest time between two wake-ups of one phone (not for tests). */
    public const GAP_SECONDS = 5;

    /** SMS still waiting this long are stuck: the minute sweep wakes the phone even if it was seen just now. */
    public const STUCK_SECONDS = 40;

    /** Minutes between two wake-ups of the minute sweep while the phone stays silent; any contact starts again. */
    public const SILENT_GAPS = [1, 2, 5, 15];

    /** Providers already scheduled for a wake-up in this request. */
    private array $scheduled = [];

    public function __construct(private PushService $push, private SmsPushJobs $jobs) {}

    public function available(): bool
    {
        return $this->push->configured();
    }

    /**
     * Schedules a wake-up for the provider's sleeping phones; returns how many will be woken.
     * [now]: send it during this request instead of after the response. [force]: a test asked for
     * it, so the short gap between wake-ups is skipped (a test right after "Test wake-up").
     * The gap is only a few seconds: each wake-up carries the SMS waiting at that moment, so a
     * message saved a moment after the last wake-up needs its own (or it would wait for the sweep).
     */
    public function wake(int $providerId, bool $now = false, bool $force = false): int
    {
        if (! $this->available() || (! $force && isset($this->scheduled[$providerId]))) {
            return 0;
        }
        if (MessageProvider::query()->find($providerId)?->quietUntil()) {
            return 0; // outside sending hours: the minute sweep wakes the phone when they start
        }
        $phones = SmsPhone::query()->where('provider_id', $providerId)->where('paused', false)->whereNotNull('push_token')
            ->when(! $force, fn ($q) => $q->where(fn ($w) => $w->whereNull('woken_at')->orWhere('woken_at', '<', now()->subSeconds(self::GAP_SECONDS))))->get()
            ->filter(fn (SmsPhone $p) => $force || SmsPace::fits($p)); // at Android's limit: the minute sweep wakes it when there is room
        if ($phones->isEmpty()) {
            return 0;
        }
        $this->scheduled[$providerId] = true;
        SmsPhone::query()->whereKey($phones->modelKeys())->update(['woken_at' => now()]);
        $send = function () use ($phones, $providerId) {
            unset($this->scheduled[$providerId]);
            $this->deliver($phones);
        };
        $now ? $send() : defer($send);

        return $phones->count();
    }

    /**
     * Every minute: wake phones that still have SMS waiting. A phone seen in the last minute is
     * normally collecting by itself, so it is left alone, unless SMS have been waiting for
     * STUCK_SECONDS (it went back to sleep, or Android blocks its internet). A wake-up that got
     * no result is retried after 1, 2, 5, then every 15 minutes. SMS that wait after "no signal" on
     * that phone do not wake it before their time, and a phone at Android's limit is left alone.
     */
    public function sweep(): int
    {
        if (! $this->available()) {
            return 0;
        }
        $waiting = fn ($q, ?int $olderThan = null) => $q->selectRaw('1')->from('messages')->whereColumn('messages.provider_id', 'sms_phones.provider_id')->where('messages.status', 'queued')
            ->where(fn ($w) => $w->whereNull('messages.expires_at')->orWhere('messages.expires_at', '>', now()))
            ->where(fn ($w) => $w->whereNull('messages.next_try_at')->orWhere('messages.next_try_at', '<=', now())->orWhereColumn('messages.postponed_by', '!=', 'sms_phones.id'))
            ->when($olderThan, fn ($w) => $w->where('messages.created_at', '<', now()->subSeconds($olderThan)));
        $ids = SmsPhone::query()->withoutGlobalScopes()->whereNotNull('push_token')->where('paused', false)
            ->where(fn ($q) => $q->whereNull('woken_at')->orWhere('woken_at', '<=', now()->subMinute()))
            ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinute())->orWhereExists(fn ($w) => $waiting($w, self::STUCK_SECONDS)))
            ->whereExists(fn ($q) => $waiting($q))
            ->get()
            ->filter(fn (SmsPhone $p) => $p->woken_at === null || $p->woken_at->lte(now()->subMinutes(self::SILENT_GAPS[min($p->silent_sweeps, count(self::SILENT_GAPS) - 1)])))
            ->filter(fn (SmsPhone $p) => SmsPace::fits($p));
        $quiet = MessageProvider::query()->withoutGlobalScopes()->whereIn('id', $ids->pluck('provider_id')->unique())->get()
            ->filter(fn (MessageProvider $p) => $p->quietUntil() !== null)->modelKeys();
        $ids = $ids->reject(fn ($ph) => in_array($ph->provider_id, $quiet, true));
        if ($ids->isEmpty()) {
            return 0;
        }
        SmsPhone::query()->withoutGlobalScopes()->whereKey($ids->pluck('id'))->update(['woken_at' => now()]);
        $sent = $this->deliver($ids);
        if ($sent > 0) { // when Google cannot be reached, the phone is not the silent one
            SmsPhone::query()->withoutGlobalScopes()->whereKey($ids->pluck('id'))->update(['silent_sweeps' => DB::raw('LEAST(silent_sweeps + 1, 1000)')]);
        }

        return $sent;
    }

    /**
     * Per school: the most recently seen phone with a push key gets the waiting SMS inside its
     * wake-up (encrypted, see SmsPushJobs), so it can send even when the phone blocks its
     * internet. Every other phone, or when that is not possible, gets a plain wake-up and
     * collects SMS over the internet. Returns how many pushes Google accepted.
     *
     * @param  Collection<int, SmsPhone>  $phones
     */
    private function deliver(Collection $phones): int
    {
        $sent = 0;
        $gone = [];
        $plain = [];
        foreach ($phones->groupBy('provider_id') as $group) {
            $carrier = $group->filter(fn (SmsPhone $p) => SmsPushJobs::validKey($p->push_key))->sortByDesc(fn (SmsPhone $p) => $p->last_seen_at?->getTimestamp() ?? 0)->first();
            $handed = $carrier ? $this->jobs->handOut($carrier) : null;
            if ($handed) {
                $r = $this->push->sendData([$carrier->push_token], $handed['data'], SmsPushJobs::LIFETIME_SECONDS);
                $sent += $r['sent'];
                $gone = [...$gone, ...$r['gone']];
                if ($r['sent'] > 0) {
                    $carrier->noteSmsWake();
                } else {
                    $this->jobs->giveBack($carrier, $handed['ids']); // not stuck: collected the normal way
                    $plain[] = $carrier->push_token;
                }
            }
            foreach ($group as $phone) {
                if (! $handed || $phone->id !== $carrier->id) {
                    $plain[] = $phone->push_token;
                }
            }
        }
        if ($plain !== []) {
            $r = $this->push->sendData(array_values(array_diff(array_unique($plain), $gone)), ['type' => 'sms_wake']);
            $sent += $r['sent'];
            $gone = [...$gone, ...$r['gone']];
        }
        if ($gone) {
            SmsPhone::forgetPushTokens(array_unique($gone));
        }
        if ($sent > 0) {
            SmsPhone::noteWake($phones->reject(fn (SmsPhone $p) => in_array($p->push_token, $gone, true))->pluck('id')->all());
        }

        return $sent;
    }
}
