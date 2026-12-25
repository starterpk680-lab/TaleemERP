<?php

namespace App\Modules\Communication;

use App\Models\Communication\Message;
use App\Models\Communication\SmsPhone;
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
     * @return array{data: array<string, string>, ids: list<int>}|null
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
            // Not an attempt yet: that is counted when the phone says it tried.
            Message::query()->withoutGlobalScopes()->whereIn('id', $ids)->update([
                'status' => 'sending', 'sms_phone_id' => $phone->id, 'claimed_at' => now(), 'updated_at' => now(),
            ]);

            return ['data' => ['type' => 'sms_jobs', 'v' => '1', 'n' => $data['n'], 'c' => $data['c']], 'ids' => $ids];
        });
    }

    /** The push did not reach Google: put the SMS back so they are not stuck. */
    public function giveBack(SmsPhone $phone, array $ids): void
    {
        Message::query()->withoutGlobalScopes()->whereIn('id', $ids)->where('status', 'sending')->where('sms_phone_id', $phone->id)
            ->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null, 'updated_at' => now()]);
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
