<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use Carbon\CarbonImmutable;

/**
 * An SMS that comes too late is worse than none ("absent today", read the next morning).
 * An absence alert stops at the end of its day in Pakistan, any other SMS after 3 days.
 * It then gets the status "Not sent: too late" (`expired`).
 *
 * Whoever hands out SMS uses Message::notExpired(), so nothing depends on this having run.
 */
class SmsExpiry
{
    public const DAYS = 3;

    public static function at(string $source): CarbonImmutable
    {
        return $source === 'absent_alert'
            ? CarbonImmutable::now(config('taleem.timezone', 'Asia/Karachi'))->addDay()->startOfDay()->utc()
            : CarbonImmutable::now()->addDays(self::DAYS);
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
