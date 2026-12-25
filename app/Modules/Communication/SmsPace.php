<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Android lets one app send about 30 SMS in 30 minutes, and every part of a long SMS counts
 * (Urdu: 67 letters a part). Above that it asks a question on the phone's screen, and nobody is
 * there to answer. So a phone gets no more than 28 parts in any 30 minutes, or what was chosen in
 * the app. Counting here also protects app versions that do not count themselves.
 */
class SmsPace
{
    public const PARTS = 28;

    public const MAX_PARTS = 1000;

    public const MINUTES = 30;

    /** A send that takes longer than this is announced before. */
    public const WARN_MINUTES = 60;

    /** Parts this phone may be given now. */
    public static function free(SmsPhone $phone): int
    {
        return $phone->limited_until?->isFuture() ? 0 : max(0, $phone->pace() - self::used($phone));
    }

    /** The next SMS for this phone can go now (or nothing waits). Without it a wake-up would be for nothing. */
    public static function fits(SmsPhone $phone): bool
    {
        if ($phone->limited_until?->isFuture()) {
            return false;
        }
        $next = self::waiting($phone->provider_id)->dueFor($phone->id)->orderBy('id')->value('segments');

        return $next === null || max(1, (int) $next) <= self::free($phone);
    }

    /** SMS wait because of the limit: how many, and until about when. Null when they go out straight away. */
    public static function slow(MessageProvider $provider): ?array
    {
        $f = self::forecast($provider);

        return $f && $f['paced'] ? $f : null;
    }

    /** "Sending slowly: 142 waiting, done at about 11:40 AM" */
    public static function text(MessageProvider $provider): ?string
    {
        $f = self::slow($provider);

        return $f ? "Sending slowly: {$f['waiting']} waiting, ".($f['label'] ? "done at about {$f['label']}" : 'more than the phone can send in '.SmsExpiry::DAYS.' days') : null;
    }

    /** What to say before a large send, or null when it takes no more than an hour (or an SMS company sends it). */
    public static function warning(?MessageProvider $provider, int $sms, int $parts): ?string
    {
        $f = $provider && $sms > 0 ? self::forecast($provider, $sms, $parts) : null;
        if (! $f || ! $f['paced'] || ($f['label'] && $f['minutes'] <= self::WARN_MINUTES)) {
            return null;
        }
        $end = $f['label'] ? "It will be done at about {$f['label']}." : 'That is more than can be sent in '.SmsExpiry::DAYS.' days, and SMS that wait longer are not sent.';
        $who = $f['phones'] === 1 ? 'your SMS phone' : "your {$f['phones']} SMS phones";

        return "This takes longer than an hour, because Android lets {$who} send only about {$f['per_hour']} SMS parts an hour. {$end} To finish sooner, connect a second phone or use an SMS company (SMS settings).";
    }

    /** Parts Android counted in the last 30 minutes, also failed ones, and those the phone holds now. */
    private static function used(SmsPhone $phone): int
    {
        return (int) self::counted($phone)->sum('segments');
    }

    private static function counted(SmsPhone $phone): Builder
    {
        $since = now()->subMinutes(self::MINUTES);

        return Message::query()->withoutGlobalScopes()->where('sms_phone_id', $phone->id)->where(fn ($q) => $q->where('status', 'sending')
            ->orWhere(fn ($w) => $w->whereIn('status', ['sent', 'delivered'])->where('sent_at', '>', $since))
            ->orWhere(fn ($w) => $w->where('status', 'failed')->where('updated_at', '>', $since)));
    }

    private static function waiting(int $providerId): Builder
    {
        return Message::query()->withoutGlobalScopes()->where('provider_id', $providerId)->where('channel', 'sms')->where('status', 'queued')->notExpired();
    }

    /**
     * Plays the next days forward in steps of 30 minutes per phone, with sending hours and daily limits.
     *
     * @return array{waiting: int, paced: bool, minutes: int, label: string|null, per_hour: int, phones: int}|null
     */
    private static function forecast(MessageProvider $provider, int $moreSms = 0, int $moreParts = 0): ?array
    {
        if ($provider->driver !== 'taleem_phone') {
            return null;
        }
        $w = self::waiting($provider->id)->selectRaw('count(*) c, coalesce(sum(segments), 0) p')->toBase()->first();
        $sms = (int) $w->c + $moreSms;
        $parts = max($sms, (int) $w->p + $moreParts);
        $all = SmsPhone::query()->withoutGlobalScopes()->where('provider_id', $provider->id)->where('paused', false)->get()->reject(fn (SmsPhone $p) => ($p->device['sms_allowed'] ?? true) === false);
        $phones = $all->filter->reachable();
        $phones = $phones->isEmpty() ? $all : $phones;
        if ($sms === 0 || $phones->isEmpty()) {
            return null;
        }
        $perSms = $parts / $sms;
        $now = CarbonImmutable::now();
        $end = $now->addDays(SmsExpiry::DAYS);
        $out = ['waiting' => $sms, 'per_hour' => (int) $phones->sum(fn (SmsPhone $p) => $p->pace()) * 60 / self::MINUTES, 'phones' => $phones->count()];
        // Per phone: when it sends next, how many parts then, and how many SMS are left of its day.
        $lines = $phones->map(function (SmsPhone $p) use ($now) {
            $free = self::free($p);
            $last = $free < $p->pace() ? self::counted($p)->max('sent_at') : null;

            return ['pace' => $p->pace(), 'at' => $now, 'cap' => $free, 'limit' => max(1, $p->daily_limit), 'left' => max(0, $p->daily_limit - $p->sentTodayCount()), 'day' => $now->startOfDay(),
                'next' => $p->limited_until?->isFuture() ? CarbonImmutable::instance($p->limited_until) : CarbonImmutable::parse($last ?? $now)->addMinutes(self::MINUTES)];
        })->values()->all();
        $paced = $parts > array_sum(array_column($lines, 'cap'));
        $done = $now;
        while ($parts > 0) {
            usort($lines, fn ($a, $b) => $a['at'] <=> $b['at']);
            $l = &$lines[0];
            $at = $l['at'];
            if ($at->gt($end)) {
                return $out + ['paced' => $paced, 'minutes' => (int) $now->diffInMinutes($at), 'label' => null];
            }
            if (! $at->isSameDay($l['day'])) {
                $l['day'] = $at->startOfDay();
                $l['left'] = $l['limit'];
            }
            if ($quiet = $provider->quietUntil($at)) {
                $l['at'] = CarbonImmutable::instance($quiet);
                $l['cap'] = $l['pace'];
            } elseif ($l['left'] <= 0) {
                $l['at'] = $at->addDay()->startOfDay();
                $l['cap'] = $l['pace'];
            } else {
                $n = min($parts, $l['cap'], (int) ceil($l['left'] * $perSms));
                if ($n > 0) {
                    $parts -= $n;
                    $l['left'] -= (int) ceil($n / $perSms);
                    $done = $at;
                }
                $l['at'] = $l['next']->gt($at) ? $l['next'] : $at->addMinutes(self::MINUTES);
                $l['cap'] = $l['pace'];
            }
            unset($l);
        }

        return $out + ['paced' => $paced, 'minutes' => (int) $now->diffInMinutes($done), 'label' => self::label($done->addMinutes(2))];
    }

    /** "11:40 AM", "9:05 AM tomorrow" or "9:05 AM on 30 Dec", Pakistan time, rounded up to 5 minutes. */
    private static function label(CarbonInterface $at): string
    {
        $at = $at->copy()->setTimezone(config('taleem.timezone', 'Asia/Karachi'))->ceilMinutes(5);

        return $at->format('g:i A').($at->isToday() ? '' : ($at->isTomorrow() ? ' tomorrow' : ' on '.$at->format('j M')));
    }
}
