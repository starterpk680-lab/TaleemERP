<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Communication\SmsSettingsController;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Modules\Communication\SmsPace;
use App\Modules\Communication\SmsPhoneHealth;
use App\Modules\Communication\SmsPhoneSelfTest;
use App\Modules\Communication\SmsPhoneWaker;
use App\Modules\Communication\SmsPushJobs;
use App\Modules\Communication\SmsTryLater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * TaleemERP SMS Phone app: pairing with a code, checking in, collecting
 * queued SMS and reporting what happened. Messages are claimed in a locked
 * transaction so two phones never send the same SMS.
 */
class GatewayController extends Controller
{
    /** How often the app should ask for work (seconds). */
    private const POLL_BUSY = 5;

    /** The school chose so many SMS a minute: the next one is due within seconds. */
    private const POLL_PACED = 10;

    private const POLL_IDLE = 30;

    public function __construct(private TenantContext $tenant) {}

    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school' => ['nullable', 'string', 'max:60'], // older app versions sent it; the code alone is enough now
            'code' => ['required', 'digits:8'],
            'device' => ['nullable', 'array'], 'device.brand' => ['nullable', 'string', 'max:40'], 'device.model' => ['nullable', 'string', 'max:60'],
            'device.android' => ['nullable', 'string', 'max:20'], 'device.app_version' => ['nullable', 'string', 'max:20'],
            'sims' => ['nullable', 'array', 'max:4'], 'sims.*.slot' => ['integer', 'between:0,3'], 'sims.*.carrier' => ['nullable', 'string', 'max:40'], 'sims.*.number' => ['nullable', 'string', 'max:20'],
        ]);
        $entry = Cache::pull(SmsSettingsController::pairKey($data['code']));
        $school = is_array($entry) ? Institution::withPlatform()->whereKey($entry['institution'])->where('status', 'active')->first() : null;
        if ($school && ! empty($data['school']) && strtolower(trim($data['school'])) !== $school->slug) {
            $school = null;
        }
        $providerId = $school ? $entry['provider'] : null;
        if (! $providerId) {
            return response()->json(['message' => 'This code is wrong or has expired. Get a new code from SMS settings on the website.', 'errors' => ['code' => ['Wrong or expired code.']]], 422);
        }

        return $this->tenant->runAs($school, function () use ($data, $providerId, $school) {
            $provider = MessageProvider::query()->findOrFail($providerId);
            $token = 'gw_'.Str::random(48);
            $d = $data['device'] ?? [];
            $phone = new SmsPhone([
                'provider_id' => $provider->id,
                'name' => trim(($d['brand'] ?? '').' '.($d['model'] ?? '')) ?: 'School phone',
                'device' => $d, 'sims' => $data['sims'] ?? [],
            ]);
            $phone->forceFill(['token_hash' => SmsPhone::hashToken($token), 'last_seen_at' => now()])->save();

            return response()->json(['token' => $token, 'phone' => ['id' => $phone->id, 'name' => $phone->name], 'school' => ['name' => $school->name, 'slug' => $school->slug], 'poll_seconds' => self::POLL_IDLE], 201);
        });
    }

    /** Battery, charging, network and SIMs; answers with settings and how much is waiting. */
    public function heartbeat(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate([
            'battery' => ['nullable', 'integer', 'between:0,100'], 'charging' => ['nullable', 'boolean'], 'network' => ['nullable', 'string', 'max:20'],
            'sims' => ['nullable', 'array', 'max:4'], 'sims.*.slot' => ['integer', 'between:0,3'], 'sims.*.carrier' => ['nullable', 'string', 'max:40'], 'sims.*.number' => ['nullable', 'string', 'max:20'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'sms_allowed' => ['nullable', 'boolean'],
            'push_token' => ['nullable', 'string', 'max:255'],
            'wake_mode' => ['nullable', 'in:always,push'],
            // Phone-side diagnostics shown on the website's phone card.
            'bg_data' => ['nullable', 'boolean'], // false = Data Saver / phone settings block its background internet
            'last_wake' => ['nullable', 'string', 'max:160'], // e.g. "19 Dec, 9:20 AM · Answered in 3 s, nothing waiting."
            // Key the phone made for itself: waiting SMS can then travel inside the wake-up, encrypted (SmsPushJobs).
            'push_key' => ['nullable', 'string', 'size:44'],
            // SMS parts in 30 minutes the app works with (SmsPace); more than 28 is not used.
            'sms_pace' => ['nullable', 'integer', 'between:10,'.SmsPace::MAX_PARTS],
            // Wake-ups of the last 7 days, and how many Google delivered with a lower priority (late).
            'wakes' => ['nullable', 'array'], 'wakes.total' => ['required_with:wakes', 'integer', 'between:0,100000'], 'wakes.lowered' => ['required_with:wakes', 'integer', 'between:0,100000'],
            // The daily self-test this phone was just woken by (SmsPhoneSelfTest).
            'wake_check' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($data['push_key']) && SmsPushJobs::validKey($data['push_key']) && $phone->push_key !== $data['push_key']) {
            $phone->forceFill(['push_key' => $data['push_key']]);
        }
        if (filled($data['push_token'] ?? null)) {
            $phone->takePushToken($data['push_token']);
        }
        if (isset($data['sms_pace'])) {
            $phone->forceFill(['pace' => $data['sms_pace']]);
        }
        if (isset($data['wake_mode'])) {
            $phone->forceFill(['wake_mode' => $data['wake_mode']]);
        }
        $phone->markSeen()->forceFill(array_filter([
            'battery' => $data['battery'] ?? null, 'charging' => $data['charging'] ?? null, 'network' => $data['network'] ?? null,
            'sims' => $data['sims'] ?? null,
            'device' => isset($data['app_version']) || isset($data['sms_allowed']) || isset($data['bg_data']) || isset($data['last_wake']) || isset($data['wakes'])
                ? array_filter([
                    ...($phone->device ?? []),
                    ...array_filter(['app_version' => $data['app_version'] ?? null, 'sms_allowed' => $data['sms_allowed'] ?? null, 'bg_data' => $data['bg_data'] ?? null, 'last_wake' => $data['last_wake'] ?? null, 'wakes' => $data['wakes'] ?? null], fn ($v) => $v !== null),
                ], fn ($v) => $v !== null)
                : null,
        ], fn ($v) => $v !== null))->save();
        SmsPhoneSelfTest::answered($phone, $data['wake_check'] ?? null, isset($phone->device['wakes']));

        return response()->json($this->state($phone));
    }

    /** Hands out up to [limit] queued SMS to this phone. */
    public function jobs(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $limit = max(1, min(20, $request->integer('limit', 10)));
        // An app that counts itself says how many SMS parts it may send now; it knows best.
        $parts = $request->validate(['parts' => ['nullable', 'integer', 'min:0']])['parts'] ?? null;
        // The SMS a newer app still has (waiting, being sent, or not reported yet); null when it does not say.
        $held = is_array($request->input('held')) ? array_values(array_filter($request->input('held'), 'is_int')) : null;
        if ($parts > 0) {
            $phone->forceFill(['limited_until' => null]);
        }
        $phone->markSeen()->save();
        SmsPushJobs::noteUnopened([$phone->id], $held ?? []); // before it is handed those SMS again
        if ($held !== null) {
            SmsPushJobs::giveBackMissing($phone, $held);
        }
        $left = $phone->daily_limit - $phone->sentTodayCount();
        $quiet = MessageProvider::query()->find($phone->provider_id)?->quietUntil();
        if ($phone->paused || $left <= 0 || $quiet) { // outside sending hours: SMS wait until they start
            return response()->json(['jobs' => [], ...$this->state($phone)]);
        }

        $claimed = DB::transaction(function () use ($phone, $limit, $left, $parts, $held) {
            $locked = SmsPhone::query()->lockForUpdate()->findOrFail($phone->id);
            $room = $parts ?? SmsPace::free($locked);
            $people = SmsPace::people($locked); // the school's own speed; the app does not know it
            // Also SMS this phone was given inside a wake-up more than 2 minutes ago and has not
            // reported (the push was lost or could not be read): handed out again; the app's sent
            // ledger reports any it already sent instead of texting twice. An app that says what it
            // has gets the others without waiting, and never one that it has.
            $rows = Message::query()->where('provider_id', $phone->provider_id)->where('channel', 'sms')->notExpired()->whereNotIn('id', $held ?? [])
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'queued')->dueFor($phone->id))
                    ->orWhere(fn ($q) => $q->where('status', 'sending')->where('sms_phone_id', $phone->id)
                        ->when($held === null, fn ($w) => $w->where('claimed_at', '<=', now()->subMinutes(SmsPushJobs::REPORT_MINUTES)))))
                ->orderBy('id')->limit(min($limit, $left))->lockForUpdate()->get()
                // The school's speed and Android's limit. SMS the phone already holds are counted in what the website knows.
                ->takeWhile(function (Message $m) use (&$room, &$people, $parts) {
                    return ($people -= $m->status === 'sending' ? 0 : 1) >= 0 && ($room -= $parts === null && $m->status === 'sending' ? 0 : max(1, $m->segments)) >= 0;
                });
            if ($rows->isNotEmpty()) {
                Message::query()->whereIn('id', $rows->where('status', 'queued')->pluck('id'))->update(['pushed_at' => null]); // collected, not pushed
                Message::query()->whereIn('id', $rows->pluck('id'))->update(['status' => 'sending', 'sms_phone_id' => $phone->id, 'claimed_at' => now(), 'updated_at' => now()]);
            }

            return $rows;
        });

        return response()->json([
            'jobs' => $claimed->map(fn (Message $m) => ['id' => $m->id, 'to' => $m->to, 'body' => $m->body, 'segments' => $m->segments, 'sim_slot' => $phone->sim_slot])->values(),
            ...$this->state($phone),
        ]);
    }

    /** What happened to each SMS: sent, delivered, or failed (with the phone's reason). */
    public function report(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        // A report is contact too: a phone that only sends SMS from wake-ups (and never collects) is not "Not seen".
        $phone->markSeen()->save();
        $data = $request->validate([
            'results' => ['required', 'array', 'max:100'],
            'results.*.id' => ['required', 'integer'],
            'results.*.status' => ['required', 'in:sent,delivered,failed,retry,not_tried'],
            // e.g. no_signal, unconfirmed (SmsTryLater). Any text is accepted: a newer app may know more reasons.
            'results.*.reason' => ['nullable', 'string', 'max:40'],
            'results.*.error' => ['nullable', 'string', 'max:150'],
            'wait_seconds' => ['nullable', 'integer', 'between:0,'.SmsPace::MINUTES * 60], // Android's limit: no SMS before
        ]);
        $wait = $data['wait_seconds'] ?? null;
        $ids = collect($data['results'])->pluck('id');
        $mine = Message::query()->where('sms_phone_id', $phone->id)->whereIn('id', $ids)->get()->keyBy('id');
        // A late report for an SMS this phone sent but that was put back in the queue (its report
        // was delayed): count it as sent so nobody sends it again. Only this school's own SMS
        // (same provider) that no other phone has taken.
        $late = Message::query()->where('provider_id', $phone->provider_id)->whereNull('sms_phone_id')
            ->whereIn('status', ['queued', 'failed', 'expired'])->whereIn('id', $ids->diff($mine->keys()))->get()->keyBy('id');
        $sent = 0;
        $batches = [];
        foreach ($data['results'] as $r) {
            $m = $mine->get($r['id']);
            if (! $m) {
                $m = $late->get($r['id']);
                if (! $m || ! in_array($r['status'], ['sent', 'delivered'], true)) {
                    continue;
                }
                $m->forceFill(['status' => 'sending', 'sms_phone_id' => $phone->id]); // then handled as a normal report below
            }
            $batches[$m->batch_id] = true;
            switch ($r['status']) {
                case 'sent':
                    if ($m->status === 'sending') {
                        $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'attempts' => $m->attempts + 1, 'error' => null])->save();
                        $sent++;
                    }
                    break;
                case 'delivered':
                    if ($m->status === 'sending') {
                        $m->attempts++;
                        $sent++;
                    }
                    $m->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'sent_at' => $m->sent_at ?? now(), 'error' => null])->save();
                    break;
                case 'retry': // e.g. no signal for a moment: another phone, or this one later, may send it
                    if ($m->status === 'sending') { // not an old report of an SMS that was sent since
                        $reason = SmsTryLater::reason($r['reason'] ?? null, $r['error'] ?? null);
                        SmsTryLater::postpone($m, $phone->id, $reason, $r['error'] ?? null);
                        if ($reason === SmsTryLater::LIMIT) {
                            $wait ??= SmsPace::MINUTES * 60;
                        }
                    }
                    break;
                case 'not_tried': // the rest of a batch after "no signal"
                    if ($m->status === 'sending') {
                        SmsTryLater::notTried($m, $phone->id);
                    }
                    break;
                default:
                    if ($m->status !== 'delivered') {
                        $m->forceFill(['status' => 'failed', 'attempts' => $m->attempts + ($m->status === 'sending' ? 1 : 0), 'error' => 'Phone: '.($r['error'] ?? 'could not send')])->save();
                    }
            }
        }
        if ($wait) {
            $phone->forceFill(['limited_until' => now()->addSeconds($wait)])->save();
        }
        if ($sent) {
            $today = now()->toDateString();
            $phone->sent_day?->toDateString() === $today ? $phone->increment('sent_today', $sent) : $phone->forceFill(['sent_day' => $today, 'sent_today' => $sent])->save();
        }
        foreach (array_keys(array_filter($batches)) as $id) {
            if ($id) {
                MessageBatch::query()->find($id)?->refreshCounts();
            }
        }

        return response()->json(['ok' => true, ...$this->state($phone->fresh())]);
    }

    /** The app's "Disconnect" button. */
    public function unpair(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        Message::query()->where('sms_phone_id', $phone->id)->where('status', 'sending')->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null]);
        $phone->delete();

        return response()->json(['ok' => true]);
    }

    private function phone(Request $request): SmsPhone
    {
        return $request->attributes->get('sms_phone');
    }

    /** @return array<string, mixed> */
    private function state(SmsPhone $phone): array
    {
        $waiting = Message::query()->where('provider_id', $phone->provider_id)->where('status', 'queued')->notExpired()->count();
        $due = $waiting > 0 && Message::query()->where('provider_id', $phone->provider_id)->where('status', 'queued')->dueFor($phone->id)->notExpired()->exists();
        $provider = MessageProvider::query()->find($phone->provider_id);
        $active = (bool) $provider?->is_active;
        $quiet = $provider?->quietUntil();
        $slow = $waiting > 0 && $provider ? SmsPace::slow($provider) : null;

        return [
            'school' => $this->tenant->require()->name,
            'phone' => $phone->name,
            'paused' => $phone->paused,
            'active' => $active,
            'daily_limit' => $phone->daily_limit,
            'sent_today' => $phone->sentTodayCount(),
            'waiting' => $waiting,
            'sim_slot' => $phone->sim_slot,
            'poll_seconds' => ! $due || $phone->paused || $quiet ? self::POLL_IDLE : (SmsPace::fits($phone) ? self::POLL_BUSY : ($phone->rate_count && $phone->rate_unit === 'minute' ? self::POLL_PACED : self::POLL_IDLE)),
            // Outside the school's sending hours: when they start again (the app shows it).
            'quiet_until' => $quiet?->toIso8601String(),
            'quiet_until_label' => $quiet?->setTimezone(config('taleem.timezone', 'Asia/Karachi'))->format('g:i A'),
            // Android's SMS limit or the school's own speed: "Sending slowly: 142 waiting, done at about 11:40 AM".
            'paced' => $slow !== null,
            'paced_by' => $slow['by'] ?? null, // android | school
            'done_about_label' => $slow['label'] ?? null,
            // The website can wake a sleeping phone (Firebase is set up), so the app may sleep. Not while
            // its address is dead: app versions that do not know push_token_bad then at least stay on.
            'can_wake' => app(SmsPhoneWaker::class)->available() && ! $phone->needsNewPushToken(),
            // Was the last wake-up answered in time? null = never tried. "Asleep and ready" needs true.
            'wake_ok' => $phone->wake_ok,
            'wake_ok_label' => $phone->wake_answered_at ? SmsPhoneHealth::time($phone->wake_answered_at) : null,
            // Google called this phone's Firebase address dead: the app should delete it and get a new one.
            'push_token_bad' => $phone->needsNewPushToken(),
        ];
    }
}
