<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;
use App\Models\Communication\SmsPhone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puts waiting SMS inside the wake-up push itself, so the school's phone can send them
 * from its SIM even when the phone blocks the app's internet in the background (Data
 * Saver, TECNO/Infinix data control). Pushes are delivered by Google Play services, which
 * phones do not block; sending an SMS needs no internet. Results are reported later.
 *
 * The SMS (numbers and text) are encrypted with AES-256-GCM using a key the phone made for
 * itself and sent over HTTPS (sms_phones.push_key, stored encrypted). Google only carries
 * ciphertext. The SMS are claimed for that phone exactly as the jobs endpoint does, so they
 * are never handed to anyone else at the same time; the app's sent ledger and the 30-minute
 * re-queue with late-report acceptance keep it to one SMS per message.
 */
class SmsPushJobs
{
    /** FCM allows 4 KB of data; stay well below it after base64. */
    public const MAX_CIPHERTEXT = 3000;

    public const MAX_JOBS = 10;

    /** The phone ignores a push that arrives later than this (the SMS will be re-queued by then). */
    public const LIFETIME_SECONDS = 20 * 60;

    public const AAD = 'taleem-sms-v1';

    /** Without a report for this long, the phone may be handed the SMS again and is woken for it. */
    public const REPORT_MINUTES = 2;

    /** Then again after 5 minutes, then every 15 (minutes since the first wake-up: 2, 7, 22, 37…). */
    private const AGAIN = [5, 15];

    /** A phone that did not open the SMS inside a wake-up gets only plain ones for this long. */
    public const PLAIN_HOURS = 24;

    /** Contact this recent proves nothing: the phone sends its kept reports a moment after it. */
    private const CONTACT_SECONDS = 30;

    /** A valid key: base64 of 32 random bytes. */
    public static function validKey(?string $key): bool
    {
        $raw = is_string($key) ? base64_decode($key, true) : false;

        return $raw !== false && strlen($raw) === 32;
    }

    /**
     * Claims up to MAX_JOBS waiting SMS for this phone and returns the push data
     * (['type' => 'sms_jobs', ...]) and the claimed ids, or null when nothing fits or is due.
     *
     * @return array{data: array<string, string>, ids: list<int>, at: CarbonInterface}|null
     */
    public function handOut(SmsPhone $phone): ?array
    {
        if (! self::validKey($phone->push_key) || ! $phone->takesSmsInWake() || $phone->paused || ($phone->device['sms_allowed'] ?? true) === false) {
            return null;
        }
        $left = $phone->daily_limit - $phone->sentTodayCount();
        if ($left <= 0) {
            return null;
        }

        return DB::transaction(function () use ($phone, $left) {
            $locked = SmsPhone::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($phone->id);
            $room = SmsPace::free($locked);
            $people = SmsPace::people($locked);
            if ($people < 1) {
                return null;
            }
            $rows = Message::query()->withoutGlobalScopes()->where('provider_id', $phone->provider_id)->where('status', 'queued')->where('channel', 'sms')->dueFor($phone->id)->notExpired()
                ->orderBy('id')->limit(min(self::MAX_JOBS, $left, $people))->lockForUpdate()->get();
            $jobs = [];
            $data = null;
            $until = now()->addSeconds(self::LIFETIME_SECONDS);
            foreach ($rows as $m) {
                if (($room -= max(1, $m->segments)) < 0) {
                    break; // Android's limit: the rest waits
                }
                $try = [...$jobs, ['id' => $m->id, 'to' => $m->to, 'body' => $m->body, 'sim_slot' => $phone->sim_slot]];
                $end = $m->expires_at?->lt($until) ? $m->expires_at : $until; // the phone drops the wake-up when its first SMS is too late
                $candidate = $this->encrypt($phone->push_key, ['jobs' => $try, 'exp' => $end->getTimestamp()]);
                if (strlen($candidate['c']) > self::MAX_CIPHERTEXT) {
                    break; // the rest is collected the normal way
                }
                $jobs = $try;
                $until = $end;
                $data = $candidate;
            }
            if ($jobs === [] || $data === null) {
                return null;
            }
            $ids = array_column($jobs, 'id');
            $at = now();
            // Not an attempt yet: that is counted when the phone says it tried.
            Message::query()->withoutGlobalScopes()->whereIn('id', $ids)->update([
                'status' => 'sending', 'sms_phone_id' => $phone->id, 'claimed_at' => $at, 'pushed_at' => $at, 'updated_at' => now(),
            ]);

            return ['data' => ['type' => 'sms_jobs', 'v' => '1', 'n' => $data['n'], 'c' => $data['c']], 'ids' => $ids, 'at' => $at];
        });
    }

    /**
     * The app said which SMS it still has. The others that are "sending" on it are not there (a wake-up it
     * could not open, an answer that was lost): back into the queue at once.
     *
     * One exception: the wake-up may still be on its way, and then this phone sends it after all. So for
     * as long as it can arrive no other phone of the school gets that SMS; this one can have it at once.
     *
     * @param  list<int>  $held
     */
    public static function giveBackMissing(SmsPhone $phone, array $held): int
    {
        return DB::transaction(function () use ($phone, $held) {
            SmsPhone::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($phone->id);
            $alone = ! SmsPhone::query()->withoutGlobalScopes()->where('provider_id', $phone->provider_id)->whereKeyNot($phone->id)->exists();

            return Message::query()->withoutGlobalScopes()->where('sms_phone_id', $phone->id)->where('status', 'sending')->whereNotIn('id', $held)
                ->when(! $alone, fn ($q) => $q->where(fn ($w) => $w->whereNull('pushed_at')->orWhere('pushed_at', '<=', now()->subSeconds(self::LIFETIME_SECONDS))))
                ->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null, 'updated_at' => now()]);
        });
    }

    /** The push did not reach Google: put the SMS back so they are not stuck. Not those the phone collected since [at]. */
    public function giveBack(SmsPhone $phone, array $ids, CarbonInterface $at): void
    {
        Message::query()->withoutGlobalScopes()->whereIn('id', $ids)->where('status', 'sending')->where('sms_phone_id', $phone->id)->where('claimed_at', '<=', $at)
            ->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null, 'updated_at' => now()]);
    }

    /**
     * Phones that were in contact after a wake-up with SMS inside, but did not report those SMS within
     * two minutes: they could not open them, or Android did not let them send. For a day they get plain
     * wake-ups and collect their SMS, which works. A phone without any contact is not meant: it may be
     * off, or send and report later. Returns the ids of the phones that changed.
     *
     * @param  array<int>  $phoneIds
     * @param  list<int>  $held  SMS the phone says it has: it did open those
     * @return list<int>
     */
    public static function noteUnopened(array $phoneIds, array $held = []): array
    {
        $ids = SmsPhone::query()->withoutGlobalScopes()->whereKey($phoneIds)
            ->where(fn ($q) => $q->whereNull('plain_until')->orWhere('plain_until', '<=', now()))
            ->where('sms_contact_at', '<=', now()->subSeconds(self::CONTACT_SECONDS))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('messages')->whereColumn('messages.sms_phone_id', 'sms_phones.id')->where('messages.status', 'sending')->whereNotIn('messages.id', $held)
                ->where('messages.pushed_at', '<=', now()->subMinutes(self::REPORT_MINUTES))->whereColumn('messages.pushed_at', '<=', 'sms_phones.sms_contact_at'))
            ->pluck('id')->all();
        if ($ids) {
            SmsPhone::query()->withoutGlobalScopes()->whereKey($ids)->update(['plain_until' => now()->addHours(self::PLAIN_HOURS)]);
        }

        return $ids;
    }

    /**
     * Phones that must be woken again, because an SMS that travelled inside a wake-up is not reported:
     * after 2 minutes, 5 minutes later, then every 15 minutes. Any other wake-up since then counts too.
     *
     * @return Collection<int, SmsPhone>
     */
    public static function unreported(): Collection
    {
        $pushed = Message::query()->withoutGlobalScopes()->where('status', 'sending')->whereNotNull('pushed_at')->whereNotNull('sms_phone_id')
            ->where('claimed_at', '<=', now()->subMinutes(self::REPORT_MINUTES))->notExpired()->toBase()->distinct()->get(['sms_phone_id', 'pushed_at'])->groupBy('sms_phone_id');
        if ($pushed->isEmpty()) {
            return collect();
        }

        return SmsPhone::query()->withoutGlobalScopes()->whereKey($pushed->keys())->where('paused', false)->whereNotNull('push_token')->get()
            ->filter(fn (SmsPhone $p) => ! $p->limited_until?->isFuture()
                && $pushed[$p->id]->contains(fn (object $m) => $p->woken_at === null || $p->woken_at->lt(self::lastTry(CarbonImmutable::parse($m->pushed_at)))))
            ->toBase();
    }

    /** The latest moment until now at which an unreported SMS was due for another wake-up. */
    private static function lastTry(CarbonImmutable $pushed): CarbonImmutable
    {
        [$second, $every] = self::AGAIN;
        $minutes = (int) $pushed->diffInMinutes(now()) - self::REPORT_MINUTES;

        return $pushed->addMinutes(self::REPORT_MINUTES + ($minutes < $second ? 0 : $second + $every * intdiv($minutes - $second, $every)));
    }

    /**
     * SMS a phone was given but never reported (switched off, wake-up lost) go back to the queue.
     * After 30 minutes: the app keeps unconfirmed results and sends them on its next contact, so a
     * slow report is not mistaken for a lost SMS (which would text the parent twice).
     */
    public static function takeBackSilent(): int
    {
        return Message::query()->withoutGlobalScopes()->where('status', 'sending')->whereNotNull('sms_phone_id')->where('claimed_at', '<', now()->subMinutes(30))
            ->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null]);
    }

    /**
     * AES-256-GCM, 12-byte nonce, 16-byte tag appended to the ciphertext, AAD "taleem-sms-v1".
     *
     * @return array{n: string, c: string}
     */
    public function encrypt(string $keyB64, array $payload): array
    {
        $key = base64_decode($keyB64, true);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::AAD, 16);

        return ['n' => base64_encode($nonce), 'c' => base64_encode($ct.$tag)];
    }

    /** For tests and diagnostics. */
    public function decrypt(string $keyB64, string $n, string $c): ?array
    {
        $raw = base64_decode($c, true);
        if ($raw === false || strlen($raw) < 17) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 0, -16), 'aes-256-gcm', base64_decode($keyB64, true), OPENSSL_RAW_DATA, base64_decode($n, true), substr($raw, -16), self::AAD);

        return $plain === false ? null : json_decode($plain, true);
    }
}
