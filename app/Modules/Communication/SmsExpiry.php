<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use Carbon\CarbonImmutable;

/**
 * An SMS that comes too late is worse than none ("absent today", read the next morning).
 * An absence alert stops at the end of its day in Pakistan, a fee reminder after 3 days, any other
 * SMS after 24 hours. Only time inside the school's sending hours counts. It then gets the status
 * "Not sent: too late" (`expired`).
 *
 * The time starts when the phone should be done with the whole send: a daily limit, Android's limit
 * or a slow speed can make that days later, and SMS that wait their turn are not late.
 *
 * Whoever hands out SMS uses Message::notExpired(), so nothing depends on this having run.
 */
class SmsExpiry
{
    /** The longest send that is planned for; more than this is announced before (SmsPace::warning). */
    public const DAYS = 3;

    /** Hours inside the sending hours. */
    private const HOURS = ['fee_reminder' => 72];

    private const OTHER_HOURS = 24;

    /** With very short sending hours it still ends. */
    private const MAX_DAYS = 14;

    /** When [sms] new SMS with [parts] parts in all become too late. */
    public static function at(string $source, ?MessageProvider $provider = null, int $sms = 1, int $parts = 1): CarbonImmutable
    {
        if ($source === 'absent_alert') {
            return CarbonImmutable::now(config('taleem.timezone', 'Asia/Karachi'))->addDay()->startOfDay()->utc();
        }
        $start = CarbonImmutable::now()->addMinutes($provider ? SmsPace::minutes($provider, $sms, $parts) : 0);

        return self::sendingTime($start, self::HOURS[$source] ?? self::OTHER_HOURS, $provider);
    }

    /** [hours] later, leaving out the time in which the school does not send. */
    private static function sendingTime(CarbonImmutable $at, int $hours, ?MessageProvider $provider): CarbonImmutable
    {
        $end = $at->addDays(self::MAX_DAYS);
        $left = $hours * 3600;
        while ($at->lt($end)) {
            if ($morning = $provider?->quietUntil($at)) {
                $at = CarbonImmutable::instance($morning);

                continue;
            }
            $night = $provider?->nextQuiet($at);
            $open = $night ? (int) $at->diffInSeconds($night) : $left;
            if ($open >= $left) {
                return $at->addSeconds($left)->utc();
            }
            $left -= $open;
            $at = CarbonImmutable::instance($night);
        }

        return $end->utc();
    }

    /** Every minute. SMS a phone holds right now are left alone: it may just have sent them (see takeBackSilent). */
    public static function run(): int
    {
        $late = Message::query()->withoutGlobalScopes()->where('channel', 'sms')->where('status', 'queued')->where('expires_at', '<=', now())->limit(2000)->get(['id', 'batch_id']);
        if ($late->isEmpty()) {
            return 0;
        }
        $n = Message::query()->withoutGlobalScopes()->whereIn('id', $late->modelKeys())->where('status', 'queued')->update(['status' => 'expired']);
        foreach ($late->pluck('batch_id')->filter()->unique() as $id) {
            MessageBatch::query()->withoutGlobalScopes()->find($id)?->refreshCounts();
        }

        return $n;
    }
}
