<?php

namespace App\Core\Push;

use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Instant phone notifications through Firebase Cloud Messaging (HTTP v1).
 *
 * - Every in-app notification for a user who has the app signed in on a phone
 *   is also written to the push outbox.
 * - The outbox is sent right after the web response has gone to the browser
 *   (no waiting for the teacher), and anything left over is retried by the
 *   every-minute cron, up to 5 times within 24 hours.
 * - Messages are high priority with a small payload, so they arrive within
 *   seconds even on 2G, like a chat message.
 * - Phones Google reports as gone (app removed, signed out) are forgotten.
 * - Big audiences (more than one wave, 1,000 people by default) are sent in waves a
 *   minute apart, so a whole school does not open the app in the same second. Urgent
 *   messages (e.g. "school closed today") go to everyone at once.
 *
 * When FCM is not configured nothing is queued and nothing pretends to send:
 * System status shows "not configured" and the bell keeps working.
 */
class PushService
{
    public const MAX_ATTEMPTS = 5;

    /** Notification type → Android notification channel in the app. */
    public const CHANNELS = ['homework' => 'homework', 'diary' => 'diary', 'notice' => 'notices', 'result' => 'results', 'fees' => 'fees', 'attendance' => 'attendance', 'reminder' => 'reminder_alerts', 'chat' => 'chat'];

    private bool $flushScheduled = false;

    public function configured(): bool
    {
        $path = (string) config('services.fcm.credentials');

        return filled(config('services.fcm.project_id')) && $path !== '' && is_readable($path);
    }

    /** Users (of the given ids) who have at least one phone that can receive pushes. */
    public function reachable(iterable $userIds): array
    {
        $ids = collect($userIds)->map(fn ($i) => (int) $i)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('personal_access_tokens')->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $ids)->whereNotNull('push_token')->distinct()->pluck('tokenable_id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * Adds a push for each user who has the app on a phone and sends them
     * after the response. Returns how many users will get a push.
     *
     * @param  array<string, string|int|null>  $data
     */
    public function queue(iterable $userIds, ?int $institutionId, string $type, string $title, ?string $body = null, array $data = [], bool $urgent = false): int
    {
        if (! $this->configured()) {
            return 0;
        }
        $users = $this->reachable($userIds);
        if (! $users) {
            return 0;
        }
        $now = now();
        $payload = json_encode(array_filter(['type' => $type, ...array_map(fn ($v) => $v === null ? null : (string) $v, $data)], fn ($v) => $v !== null));
        // Waves: the first group now, then one group per minute (urgent: everyone now).
        $wave = max(50, (int) config('taleem.push_wave_per_minute', 1000));
        foreach (array_chunk($users, 500) as $c => $chunk) {
            DB::table('push_outbox')->insert(array_map(function ($u, $i) use ($institutionId, $type, $title, $body, $payload, $now, $urgent, $wave, $c) {
                $minute = $urgent ? 0 : intdiv($c * 500 + $i, $wave);

                return [
                    'institution_id' => $institutionId, 'user_id' => $u, 'type' => $type,
                    'title' => mb_substr($title, 0, 150), 'body' => $body !== null ? mb_substr($body, 0, 300) : null,
                    'data' => $payload, 'created_at' => $now, 'send_after' => $minute > 0 ? $now->copy()->addMinutes($minute) : null,
                ];
            }, $chunk, array_keys($chunk)));
        }
        if (! $this->flushScheduled) {
            $this->flushScheduled = true;
            defer(function () {
                $this->flushScheduled = false;
                $this->flush(budgetSeconds: 20);
            });
        }

        return count($users);
    }

    /**
     * Sends pushes that are due (newest day only), batch after batch until none are due
     * or the time budget is used. Returns how many phones accepted.
     */
    public function flush(int $limit = 300, int $budgetSeconds = 45): int
    {
        if (! $this->configured()) {
            return 0;
        }
        $until = microtime(true) + $budgetSeconds;
        $delivered = 0;
        do {
            [$rows, $ok] = $this->flushBatch($limit);
            $delivered += $ok;
        } while ($rows === $limit && microtime(true) < $until);

        return $delivered;
    }

    /** @return array{0: int, 1: int} rows claimed, phones that accepted */
    private function flushBatch(int $limit): array
    {
        $rows = DB::table('push_outbox')->whereNull('sent_at')->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where('created_at', '>=', now()->subDay())
            ->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', now()))
            ->orderBy('id')->limit($limit)->get();
        if ($rows->isEmpty()) {
            return [0, 0];
        }
        // Claim the rows so a parallel cron run does not send them again.
        DB::table('push_outbox')->whereIn('id', $rows->pluck('id'))->increment('attempts');

        $tokens = DB::table('personal_access_tokens')->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $rows->pluck('user_id')->unique())->whereNotNull('push_token')
            ->get(['tokenable_id', 'push_token'])->groupBy('tokenable_id')
            ->map(fn ($g) => $g->pluck('push_token')->unique()->values());

        $jobs = [];
        foreach ($rows as $row) {
            foreach ($tokens->get($row->user_id, collect()) as $token) {
                $jobs[] = [$row, $token];
            }
        }
        try {
            $access = $this->accessToken();
        } catch (Throwable $e) {
            Log::warning('FCM sign-in failed: '.$e->getMessage());
            DB::table('push_outbox')->whereIn('id', $rows->pluck('id'))->update(['last_error' => 'Could not sign in to Firebase']);

            return [0, 0];
        }

        $url = 'https://fcm.googleapis.com/v1/projects/'.config('services.fcm.project_id').'/messages:send';
        $delivered = [];
        $failed = [];
        $gone = [];
        foreach (array_chunk($jobs, 25) as $batch) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($job) => $pool->withToken($access)->timeout(10)->connectTimeout(5)->post($url, ['message' => $this->message($job[0], $job[1])]),
                $batch,
            ));
            foreach ($batch as $i => [$row, $token]) {
                $res = $responses[$i] ?? null;
                if ($res instanceof Response && $res->successful()) {
                    $delivered[$row->id] = true;
                } elseif ($res instanceof Response && $this->tokenGone($res)) {
                    $gone[] = $token;
                    $delivered[$row->id] ??= false; // nothing left to retry for this phone
                } else {
                    $failed[$row->id] = $res instanceof Response ? 'HTTP '.$res->status() : 'Network error';
                }
            }
        }

        if ($gone) {
            DB::table('personal_access_tokens')->whereIn('push_token', array_unique($gone))->update(['push_token' => null, 'push_updated_at' => now()]);
        }
        // A row is done when no phone of that user failed with a retryable error.
        $done = $rows->pluck('id')->reject(fn ($id) => isset($failed[$id]))->all();
        if ($done) {
            DB::table('push_outbox')->whereIn('id', $done)->update(['sent_at' => now(), 'last_error' => null]);
        }
        foreach ($failed as $id => $error) {
            DB::table('push_outbox')->where('id', $id)->update(['last_error' => $error]);
        }

        return [$rows->count(), count(array_filter($delivered))];
    }

    /** The FCM message: visible notification + data the app uses to open the right school and screen. */
    private function message(object $row, string $token): array
    {
        $data = json_decode((string) $row->data, true) ?: [];
        $data['push_id'] = (string) $row->id;
        $channel = self::CHANNELS[$row->type] ?? 'general';

        return [
            'token' => $token,
            'notification' => array_filter(['title' => $row->title, 'body' => $row->body]),
            'data' => array_map('strval', $data),
            'android' => [
                'priority' => 'HIGH',
                'ttl' => '86400s',
                'notification' => ['channel_id' => $channel, 'sound' => 'default', 'tag' => $row->type.'-'.$row->id, 'click_action' => 'store.taleemerp.OPEN'],
            ],
        ];
    }

    /**
     * Silent, high-priority data messages (no notification shown), sent now.
     * Used to wake the school's SMS phone, like a chat app is woken for a new message.
     *
     * @param  list<string>  $tokens
     * @param  array<string, string>  $data
     * @return array{sent: int, gone: list<string>}
     */
    public function sendData(array $tokens, array $data, int $ttlSeconds = 600): array
    {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (! $tokens || ! $this->configured()) {
            return ['sent' => 0, 'gone' => []];
        }
        try {
            $access = $this->accessToken();
        } catch (Throwable $e) {
            Log::warning('FCM sign-in failed: '.$e->getMessage());

            return ['sent' => 0, 'gone' => []];
        }
        $url = 'https://fcm.googleapis.com/v1/projects/'.config('services.fcm.project_id').'/messages:send';
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($token) => $pool->withToken($access)->timeout(10)->connectTimeout(5)->post($url, ['message' => [
                'token' => $token,
                'data' => array_map('strval', $data),
                'android' => ['priority' => 'HIGH', 'ttl' => $ttlSeconds.'s'],
            ]]),
            $tokens,
        ));
        $sent = 0;
        $gone = [];
        foreach ($tokens as $i => $token) {
            $res = $responses[$i] ?? null;
            if ($res instanceof Response && $res->successful()) {
                $sent++;
            } elseif ($res instanceof Response && $this->tokenGone($res)) {
                $gone[] = $token;
            }
        }

        return ['sent' => $sent, 'gone' => $gone];
    }

    /**
     * Google says the address itself is dead. A 404 alone is not enough (a wrong project id gives
     * one too), nor is INVALID_ARGUMENT: it also means a faulty message, e.g. one that is too big.
     */
    private function tokenGone(Response $res): bool
    {
        $details = collect($res->json('error.details', []));
        $codes = $details->pluck('errorCode');
        if ($codes->contains('UNREGISTERED')) {
            return true;
        }
        if (! $codes->contains('INVALID_ARGUMENT') && $res->json('error.status') !== 'INVALID_ARGUMENT') {
            return false;
        }

        return $details->pluck('fieldViolations')->flatten(1)->contains(fn ($v) => ($v['field'] ?? null) === 'message.token')
            || str_contains(strtolower((string) $res->json('error.message')), 'registration token');
    }

    /** OAuth access token from the service account (signed JWT), cached for 50 minutes. */
    private function accessToken(): string
    {
        return Cache::remember('fcm:access-token', 3000, function () {
            $sa = json_decode((string) file_get_contents((string) config('services.fcm.credentials')), true);
            if (! is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
                throw new \RuntimeException('The Firebase service account file is not valid.');
            }
            $now = time();
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $b64(json_encode(['iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
            $signature = '';
            if (! openssl_sign("{$head}.{$claims}", $signature, $sa['private_key'], 'sha256WithRSAEncryption')) {
                throw new \RuntimeException('Could not sign the Firebase request.');
            }
            $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "{$head}.{$claims}.".$b64($signature),
            ]);
            $token = $res->json('access_token');
            if (! $res->successful() || ! is_string($token)) {
                throw new \RuntimeException('Firebase refused the service account (HTTP '.$res->status().').');
            }

            return $token;
        });
    }

    /** For System status. */
    public function stats(): array
    {
        return [
            'configured' => $this->configured(),
            'phones' => DB::table('personal_access_tokens')->whereNotNull('push_token')->count(),
            'waiting' => DB::table('push_outbox')->whereNull('sent_at')->where('attempts', '<', self::MAX_ATTEMPTS)->where('created_at', '>=', now()->subDay())->count(),
            'sent_today' => DB::table('push_outbox')->where('sent_at', '>=', now()->subDay())->count(),
        ];
    }
}
