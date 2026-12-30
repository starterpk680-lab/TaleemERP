<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Models\Communication\SmsPhone;
use App\Models\Communication\SmsPhoneCheck;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What is true about a school's SMS phone, in words people understand. Never "ready" without proof. */
class SmsPhoneHealth
{
    /** SMS wait and the phone says nothing for this long: it does not answer. */
    public const SILENT_MINUTES = 15;

    /** Fewer wake-ups than this say nothing about delays. */
    private const MIN_WAKES = 5;

    public static function canWake(SmsPhone $p): bool
    {
        return filled($p->push_token) && app(PushService::class)->configured();
    }

    /** No sign of life although it should have given one. */
    public static function silent(SmsPhone $p): bool
    {
        $limit = now()->subMinutes(self::SILENT_MINUTES);
        if ($p->last_seen_at?->gt($limit)) {
            return false;
        }

        return ! self::canWake($p) || ($p->silent_since !== null && $p->silent_since->lte($limit));
    }

    /** Android delays many of its wake-ups (counts of the last 7 days, from the app). */
    public static function delayed(SmsPhone $p): bool
    {
        $total = (int) ($p->device['wakes']['total'] ?? 0);

        return $total >= self::MIN_WAKES && 3 * (int) ($p->device['wakes']['lowered'] ?? 0) >= $total;
    }

    /** @return array{status: string, label: string} */
    public static function of(SmsPhone $p): array
    {
        if ($p->paused) {
            return ['status' => 'paused', 'label' => 'Paused'];
        }
        if (($p->device['sms_allowed'] ?? true) === false || ($p->device['bg_data'] ?? true) === false) {
            return ['status' => 'blocked', 'label' => 'Phone blocks the app'];
        }
        if ($p->online()) {
            return ['status' => 'connected', 'label' => 'Connected'];
        }
        if (self::silent($p) || ! $p->reachable()) {
            return ['status' => 'not_answering', 'label' => 'Not answering'];
        }
        // A wake-up of this moment does not count against it yet.
        if ($p->wake_ok && ($p->silent_since === null || $p->silent_since->gt(now()->subMinutes(SmsPhone::WAKE_ANSWER_MINUTES)))) {
            return ['status' => 'ready', 'label' => 'Asleep and ready'];
        }
        $since = $p->wake_answered_at ?? $p->last_seen_at;

        return ['status' => 'unconfirmed', 'label' => 'Not confirmed'.($since ? ' since '.self::time($since) : '')];
    }

    /** The likely reason that a phone is silent, and what to do. */
    public static function reason(?SmsPhone $p): string
    {
        if (! $p) {
            return 'No phone is connected. Connect one in SMS settings.';
        }
        $open = 'On that phone, open the TaleemERP SMS app once.';

        return match (true) {
            $p->battery !== null && $p->battery <= 15 && ! $p->charging => "Its battery was at {$p->battery}%, so it is probably empty. Charge the phone and switch it on.",
            ($p->device['bg_data'] ?? true) === false => "The phone blocks the app's internet in the background. {$open} Then follow Keep this phone ready.",
            ! self::canWake($p) => "It cannot be woken from here, so the app must stay on. {$open}",
            self::delayed($p) => "Android delays its wake-ups. {$open} Then choose Always on.",
            default => 'It is probably switched off, has no internet, or its power saver stopped the app. Check it, then open the TaleemERP SMS app once.',
        };
    }

    /**
     * The daily self-tests of the last 14 days, oldest first.
     *
     * @param  Collection<int, SmsPhoneCheck>  $checks  of one phone
     * @return list<array{day: string, state: string, seconds: int|null}> state: ok | late | missed | none
     */
    public static function days(Collection $checks): array
    {
        $byDay = $checks->keyBy(fn (SmsPhoneCheck $c) => substr((string) $c->day, 0, 10));
        $today = CarbonImmutable::now(config('taleem.timezone', 'Asia/Karachi'))->startOfDay();
        $out = [];
        for ($i = SmsPhoneSelfTest::DAYS - 1; $i >= 0; $i--) {
            $day = $today->subDays($i);
            $c = $byDay->get($day->toDateString());
            $seconds = $c?->answered_at ? (int) max(1, abs($c->sent_at->diffInSeconds($c->answered_at))) : null;
            $limit = SmsPhone::WAKE_ANSWER_MINUTES;
            $out[] = ['day' => $day->format('j M'), 'seconds' => $seconds, 'state' => match (true) {
                $c === null => 'none',
                $seconds !== null => $seconds <= $limit * 60 ? 'ok' : 'late',
                default => $c->sent_at->gt(now()->subMinutes($limit)) ? 'none' : 'missed',
            }];
        }

        return $out;
    }

    public static function time(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(config('taleem.timezone', 'Asia/Karachi'))->format('j M, g:i A');
    }
}
