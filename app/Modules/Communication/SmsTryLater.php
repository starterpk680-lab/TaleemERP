<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;

/**
 * What happens to an SMS the school's phone could not send yet.
 *
 * No signal, airplane mode, no SMS permission or Android's SMS limit say nothing about the SMS:
 * it waits and is tried again (2, 5, 10, then every 15 minutes) and never fails because of them.
 * After Android's limit it waits the 30 minutes that Android counts.
 *
 * "Not confirmed in time" is different: the SMS may have left. It also waits, but such a try
 * counts, and after three of them we stop, or a parent could be texted again and again. Until its
 * time no other phone gets it either; after "no signal" another phone may send it at once.
 */
class SmsTryLater
{
    /** Reasons that never count as a try. */
    public const WAITS = ['no_signal', 'radio_off', 'no_permission', self::LIMIT];

    /** Android's own SMS limit: the whole phone waits (SmsPhone::limited_until). */
    public const LIMIT = 'limit';

    public const UNCONFIRMED = 'unconfirmed';

    public const MAX_ATTEMPTS = 3;

    /** Minutes to wait after the 1st, 2nd, 3rd and every later time. */
    public const WAIT_MINUTES = [2, 5, 10, 15];

    /** The reason of a report. App versions without `reason` send only an English text. */
    public static function reason(?string $reason, ?string $error): string
    {
        if (filled($reason)) {
            return $reason;
        }
        $e = strtolower((string) $error);

        return match (true) {
            str_contains($e, 'signal') => 'no_signal',
            str_contains($e, 'airplane') => 'radio_off',
            str_contains($e, 'permission') => 'no_permission',
            str_contains($e, 'sms limit') => self::LIMIT,
            str_contains($e, 'did not confirm') => self::UNCONFIRMED,
            default => 'unknown',
        };
    }

    public static function postpone(Message $m, int $phoneId, string $reason, ?string $error): void
    {
        $notSent = in_array($reason, self::WAITS, true); // for certain
        $attempts = $m->attempts + ($notSent ? 0 : 1);
        if ($attempts >= self::MAX_ATTEMPTS) {
            $m->forceFill(['status' => 'failed', 'attempts' => $attempts, 'error' => $reason === self::UNCONFIRMED
                ? 'The phone tried 3 times but Android did not confirm it. The parent may have received this SMS.'
                : 'Phone: '.($error ?? 'could not send it.')])->save();

            return;
        }
        if ($reason === self::LIMIT) {
            $m->forceFill([...self::queued($phoneId, SmsPace::MINUTES), 'error' => $error])->save();

            return;
        }
        $minutes = self::WAIT_MINUTES[min($m->postponed, count(self::WAIT_MINUTES) - 1)];
        $m->forceFill([...self::queued($notSent ? $phoneId : null, $minutes), 'attempts' => $attempts, 'postponed' => $m->postponed + 1, 'error' => $error])->save();
    }

    /** The rest of a batch: never tried, so nothing counts. It waits as long as the phone itself does. */
    public static function notTried(Message $m, int $phoneId): void
    {
        $m->forceFill(self::queued($phoneId, self::WAIT_MINUTES[0]))->save();
    }

    /** @return array<string, mixed> */
    private static function queued(?int $phoneId, int $minutes): array
    {
        return ['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null, 'next_try_at' => now()->addMinutes($minutes), 'postponed_by' => $phoneId];
    }
}
