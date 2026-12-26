<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsPhoneWaker;
use App\Modules\Communication\SmsPushJobs;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * SMS phone, part 1: a phone without signal, a phone that is switched off, a suspended school and
 * a dead Firebase address must not lose an SMS or the connection. "Old app" = the version schools
 * have installed now: it sends only an error text, never a reason.
 */
class SmsPhoneNeverLosesSmsTest extends TestCase
{
    private const NO_SIGNAL = 'No mobile signal on the SIM.';

    private const UNCONFIRMED = 'The phone did not confirm sending in time.';

    private Institution $school;

    private User $owner;

    private MessageProvider $provider;

    /** @var list<array{at: int, token: string, data: array<string, string>}> pushes Google accepted, with the minute */
    private array $pushes = [];

    /** What Google answers instead of "accepted". */
    private ?array $googleSays = null;

    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->start = Carbon::parse('2026-12-21 09:00', 'Asia/Karachi')->utc();
        $this->travelTo($this->start);
        $this->provider = $this->inTenant(fn () => MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'School phone', 'is_active' => true, 'config' => []]));
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    /** A paired phone; returns its key. */
    private function pair(string $name = 'Infinix Hot 40', array $extra = []): string
    {
        $token = 'gw_'.str_pad(md5($name), 48, 'x');
        $this->inTenant(fn () => (new SmsPhone(['provider_id' => $this->provider->id, 'name' => $name, 'device' => [], 'sims' => []]))
            ->forceFill(['token_hash' => SmsPhone::hashToken($token), 'last_seen_at' => now(), ...$extra])->save());

        return $token;
    }

    private function api(string $token, string $path, array $data = []): TestResponse
    {
        return $this->flushHeaders()->withToken($token)->postJson("/api/v1/gateway/{$path}", $data);
    }

    /** @return list<int> ids of the SMS the phone was given */
    private function collect(string $token, int $limit = 20): array
    {
        return array_column($this->api($token, 'jobs', ['limit' => $limit])->assertOk()->json('jobs'), 'id');
    }

    /** @param  list<int>  $ids */
    private function report(string $token, array $ids, string $status, array $more = []): TestResponse
    {
        return $this->api($token, 'report', ['results' => array_map(fn ($id) => ['id' => $id, 'status' => $status, ...$more], $ids)])->assertOk();
    }

    /** @return list<int> */
    private function queueSms(int $count, string $source = 'bulk'): array
    {
        $before = $this->inTenant(fn () => (int) Message::query()->max('id'));
        $this->inTenant(fn () => app(MessagingService::class)->queue('Notice', 'sms', array_map(fn ($i) => ['to' => '0300 111'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'body' => "Notice {$i}"], range(1, $count)), $this->owner, $source));

        return $this->inTenant(fn () => Message::query()->where('id', '>', $before)->orderBy('id')->pluck('id')->all());
    }

    private function sms(int $id): Message
    {
        return $this->inTenant(fn () => Message::query()->findOrFail($id));
    }

    /** @return array<string, int> how many SMS have each status */
    private function statuses(): array
    {
        return $this->inTenant(fn () => Message::query()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all());
    }

    private function useFirebase(): void
    {
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::forever('fcm:access-token', 'test-access');
        Http::swap(new Factory);
        Http::fake([
            'fcm.googleapis.com/*' => function ($request) {
                if ($this->googleSays) {
                    return Http::response(...$this->googleSays);
                }
                $this->pushes[] = ['at' => (int) $this->start->diffInMinutes(now()), 'token' => $request['message']['token'], 'data' => $request['message']['data']];

                return Http::response(['name' => 'projects/taleem-test/messages/1']);
            },
            '*' => Http::response('', 500),
        ]);
    }

    /** The website's every-minute work for [minutes] minutes, while nothing else happens. */
    private function minutesPass(int $minutes): void
    {
        for ($i = 0; $i < $minutes; $i++) {
            $this->travel(1)->minutes();
            app(SmsPhoneWaker::class)->sweep();
            if (now()->minute % 5 === 0) {
                $this->artisan('schedule:test', ['--name' => 'sms-phone-requeue']);
            }
        }
    }

    /* ------------------------------------------------------------ A1: no signal */

    public function test_a1_20_minutes_without_signal_then_every_sms_is_sent_once_old_app(): void
    {
        $token = $this->pair();
        $ids = $this->queueSms(12);
        // The installed app asks again 2 minutes after "no signal" and reports the whole batch.
        for ($minute = 0; $minute <= 20; $minute += 2) {
            $this->report($token, $got = $this->collect($token, 10) ?: [0], 'retry', ['error' => self::NO_SIGNAL]);
            $this->assertArrayNotHasKey('failed', $this->statuses(), "after {$minute} minutes");
            $this->travel(2)->minutes();
        }
        // The signal is back.
        $sent = [];
        for ($minute = 0; $minute <= 16; $minute += 2) {
            if ($got = $this->collect($token, 10)) {
                $this->report($token, $got, 'sent');
                $sent = [...$sent, ...$got];
            }
            $this->travel(2)->minutes();
        }
        sort($sent);
        $this->assertSame($ids, $sent, 'every SMS once');
        $this->assertSame(['sent' => 12], $this->statuses());
    }

    public function test_a1_reasons_that_mean_try_later_never_fail_an_sms(): void
    {
        $token = $this->pair();
        $later = [ // Android's limit has its own test: SmsPhonePaceTest
            ['reason' => 'no_signal'], ['reason' => 'radio_off'], ['reason' => 'no_permission'],
            ['error' => self::NO_SIGNAL], ['error' => 'Airplane mode is on or the SIM is off.'],
            ['error' => 'SMS permission is off. Open the TaleemERP SMS app and allow SMS.'],
        ];
        $ids = $this->queueSms(count($later));
        for ($try = 1; $try <= 6; $try++) {
            $this->assertCount(count($ids), $this->collect($token), "try {$try}");
            foreach ($ids as $i => $id) {
                $this->report($token, [$id], 'retry', $later[$i]);
            }
            $this->travel(15)->minutes();
        }
        $this->assertSame(['queued' => count($ids)], $this->statuses());
    }

    public function test_a1_waits_2_5_10_then_15_minutes_between_tries(): void
    {
        $token = $this->pair();
        [$id] = $this->queueSms(1);
        foreach ([2, 5, 10, 15, 15] as $n => $minutes) {
            $this->assertSame([$id], $this->collect($token), 'try '.($n + 1));
            $this->report($token, [$id], 'retry', ['reason' => 'no_signal', 'error' => self::NO_SIGNAL]);
            $this->travel($minutes * 60 - 5)->seconds();
            // It still counts as waiting, but the phone is not told to hurry.
            $this->api($token, 'jobs')->assertJsonCount(0, 'jobs')->assertJsonPath('waiting', 1)->assertJsonPath('poll_seconds', 30);
            $this->travel(5)->seconds();
        }
        $this->assertSame([$id], $this->collect($token));
    }

    public function test_a1_another_phone_of_the_school_does_not_have_to_wait(): void
    {
        $noSignal = $this->pair('No signal');
        $good = $this->pair('Good signal');
        [$id] = $this->queueSms(1);
        $this->collect($noSignal);
        $this->report($noSignal, [$id], 'retry', ['error' => self::NO_SIGNAL]);
        $this->assertSame([], $this->collect($noSignal));
        $this->assertSame([$id], $this->collect($good));
    }

    public function test_a1_the_rest_of_a_batch_that_was_never_tried_loses_nothing(): void
    {
        $token = $this->pair();
        [$tried, $rest] = $this->queueSms(2);
        for ($i = 0; $i < 5; $i++) {
            $this->collect($token);
            $this->api($token, 'report', ['results' => [['id' => $tried, 'status' => 'retry', 'reason' => 'no_signal'], ['id' => $rest, 'status' => 'not_tried']]])->assertOk();
            $this->travel(15)->minutes();
        }
        $this->assertSame('queued', $this->sms($rest)->status);
        $this->assertSame(0, $this->sms($rest)->attempts);
        $this->assertContains($rest, $this->collect($token));
    }

    public function test_a1_a_reason_from_a_newer_app_does_not_make_the_website_refuse_the_report(): void
    {
        $token = $this->pair();
        [$a, $b] = $this->queueSms(2);
        $this->collect($token);
        $this->api($token, 'report', ['results' => [['id' => $a, 'status' => 'sent'], ['id' => $b, 'status' => 'retry', 'reason' => 'something_new', 'error' => 'Something new']]])->assertOk();
        $this->assertSame(['sent', 'queued'], [$this->sms($a)->status, $this->sms($b)->status]);
        $this->assertSame(1, $this->sms($b)->attempts);
    }

    /** It may have left the phone: signal problems do not use up its tries, but the parent is never texted again and again. */
    public function test_a1_not_confirmed_in_time_is_tried_at_most_three_times_whatever_happened_between(): void
    {
        $token = $this->pair();
        [$id] = $this->queueSms(1);
        $texted = 0;
        for ($i = 0; $i < 12; $i++) {
            if ($this->collect($token)) {
                $unconfirmed = $i % 2 === 1;
                $texted += $unconfirmed ? 1 : 0;
                $this->report($token, [$id], 'retry', ['error' => $unconfirmed ? self::UNCONFIRMED : self::NO_SIGNAL]);
            }
            $this->travel(15)->minutes();
        }
        $this->assertSame(3, $texted);
        $this->assertSame('failed', $this->sms($id)->status);
        $this->assertStringContainsString('may have', $this->sms($id)->error);
    }

    public function test_a1_an_old_try_later_report_that_arrives_twice_does_not_send_a_sent_sms_again(): void
    {
        $token = $this->pair();
        [$id] = $this->queueSms(1);
        $this->collect($token);
        $this->report($token, [$id], 'sent');
        $this->report($token, [$id], 'retry', ['error' => self::NO_SIGNAL]);
        $this->assertSame('sent', $this->sms($id)->status);
    }

    public function test_a1_not_confirmed_but_then_delivered_is_not_sent_again(): void
    {
        $token = $this->pair();
        [$id] = $this->queueSms(1);
        $this->collect($token);
        $this->report($token, [$id], 'retry', ['error' => self::UNCONFIRMED]);
        $this->report($token, [$id], 'delivered');
        $this->travel(20)->minutes();
        $this->assertSame([], $this->collect($token));
        $this->assertSame('delivered', $this->sms($id)->status);
    }

    /** It may have left the first phone, and only that phone can still learn whether it did. */
    public function test_a1_after_not_confirmed_no_other_phone_gets_it_before_its_time(): void
    {
        $this->useFirebase();
        $first = $this->pair('First');
        $second = $this->pair('Second', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32)), 'last_seen_at' => now()->subHour()]);
        foreach ([['reason' => 'unconfirmed'], ['error' => self::UNCONFIRMED]] as $said) {
            [$id] = $this->queueSms(1);
            $this->travel(1)->minutes();
            $this->assertSame([$id], $this->collect($first));
            $this->report($first, [$id], 'retry', $said);
            $this->pushes = [];
            $this->minutesPass(1);
            $this->assertSame([], $this->pushes, 'not inside a wake-up');
            $this->assertSame([], $this->collect($second), 'not collected');
            $this->travel(1)->minutes();
            $this->assertSame([$id], $this->collect($second), 'its waiting time is over');
            $this->report($second, [$id], 'sent');
        }
    }

    /* ------------------------------------------------------------ A3 (simple): too late */

    public function test_a3_an_absence_alert_stops_at_the_end_of_the_day_in_pakistan(): void
    {
        $token = $this->pair();
        [$absent] = $this->queueSms(1, 'absent_alert');
        [$other] = $this->queueSms(1);
        $this->travelTo(Carbon::parse('2026-12-21 23:59:50', 'Asia/Karachi'));
        $this->assertSame([$absent, $other], $this->collect($token), 'still today');
        $this->report($token, [$absent, $other], 'retry', ['reason' => 'no_signal']);

        // Midnight in Pakistan is 19:00 UTC. Not handed out from that second, whether or not the cron ran.
        $this->travelTo(Carbon::parse('2026-12-22 00:10', 'Asia/Karachi'));
        $this->api($token, 'heartbeat')->assertJsonPath('waiting', 1);
        $this->assertSame([$other], $this->collect($token));
        $this->artisan('schedule:test', ['--name' => 'sms-expire'])->assertSuccessful();
        $this->assertSame('expired', $this->sms($absent)->status);
        $this->assertSame('Not sent: too late', Message::STATUSES['expired']);
        $this->assertSame('sending', $this->sms($other)->status);

        // The outbox shows it: the batch is finished, with one SMS not sent, and "Retry failed" is not offered.
        $batch = $this->inTenant(fn () => $this->sms($absent)->batch);
        $this->assertSame(['done', 0, 1], [$batch->status, $batch->sent, $batch->failed]);
        $this->flushHeaders()->actingAs($this->owner)->get("/app/al-noor/communication/outbox/{$batch->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('counts.expired', 1)->where('canRetry', false)->where('messages.data.0.status', 'expired'));
    }

    public function test_a3_a_fee_reminder_stops_after_3_days_and_others_after_24_hours(): void
    {
        $token = $this->pair();
        $ids = [...$this->queueSms(1, 'fee_reminder'), ...$this->queueSms(1), ...$this->queueSms(1, 'result')];
        // The test SMS from the settings page is made another way.
        $this->inTenant(fn () => MessagingService::driver($this->provider)->send('+923001110009', 'Test'));
        $this->travel(24 * 60 - 1)->minutes();
        $this->assertCount(4, $got = $this->collect($token), 'one minute before');
        $this->report($token, $got, 'not_tried');
        $this->travel(5)->minutes();
        $this->assertSame([$ids[0]], $got = $this->collect($token), 'the fee reminder');
        $this->report($token, $got, 'not_tried');
        $this->travel(2 * 24 * 60 - 5)->minutes();
        $this->assertSame([$ids[0]], $got = $this->collect($token), 'one minute before');
        $this->report($token, $got, 'not_tried');
        $this->travel(5)->minutes();
        $this->assertSame([], $this->collect($token));
        $this->artisan('schedule:test', ['--name' => 'sms-expire'])->assertSuccessful();
        $this->assertSame(['expired' => 4], $this->statuses());
        $this->assertSame('expired', $this->sms($ids[0])->status);
    }

    public function test_a3_an_expired_sms_is_never_pushed_and_wakes_nobody(): void
    {
        $this->useFirebase();
        $this->pair('Off', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32)), 'last_seen_at' => now()->subHour()]);
        $this->queueSms(1, 'absent_alert');
        $this->travelTo(Carbon::parse('2026-12-22 08:00', 'Asia/Karachi'));
        $this->assertSame(0, app(SmsPhoneWaker::class)->sweep());
        [$new] = $this->queueSms(1);
        $this->travel(1)->minutes();
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($this->provider->id, now: true, force: true));
        $this->assertSame(['sms_jobs'], array_column(array_column($this->pushes, 'data'), 'type'));
        $this->assertSame('sending', $this->sms($new)->status);
        $this->assertSame(['queued' => 1, 'sending' => 1], $this->statuses());
    }

    /** The phone drops a wake-up that arrives after its `exp`. */
    public function test_a3_a_wake_up_that_is_under_way_expires_with_its_sms(): void
    {
        $this->useFirebase();
        $key = base64_encode(random_bytes(32));
        $this->pair('Late', ['push_token' => 'tok', 'push_key' => $key, 'last_seen_at' => now()->subHour()]);
        $this->travelTo(Carbon::parse('2026-12-21 23:50', 'Asia/Karachi'));
        $this->queueSms(1, 'absent_alert');
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($this->provider->id, now: true, force: true));
        $data = $this->pushes[0]['data'];
        $this->assertSame(Carbon::parse('2026-12-22 00:00', 'Asia/Karachi')->getTimestamp(), app(SmsPushJobs::class)->decrypt($key, $data['n'], $data['c'])['exp']);
    }

    public function test_a3_an_sms_that_expires_while_the_phone_has_it(): void
    {
        $token = $this->pair();
        [$lost, $sent] = $this->queueSms(2, 'absent_alert');
        $this->travelTo(Carbon::parse('2026-12-21 23:55', 'Asia/Karachi'));
        $this->assertCount(2, $this->collect($token));
        $this->travel(10)->minutes();
        $this->assertSame([], $this->collect($token), 'not handed out a second time');
        $this->travel(30)->minutes();
        $this->artisan('schedule:test', ['--name' => 'sms-phone-requeue']);
        $this->artisan('schedule:test', ['--name' => 'sms-expire']);
        $this->assertSame(['expired' => 2], $this->statuses());
        // The phone had sent one before midnight; its report comes late but is the truth.
        $this->report($token, [$sent], 'sent');
        $this->assertSame(['expired', 'sent'], [$this->sms($lost)->status, $this->sms($sent)->status]);
    }

    public function test_a3_retry_gives_an_sms_new_time_but_never_revives_yesterdays_absence_alert(): void
    {
        $token = $this->pair();
        [$absent] = $this->queueSms(1, 'absent_alert');
        [$notice] = $this->queueSms(1);
        $this->report($token, $this->collect($token), 'failed', ['error' => 'No balance']);
        $this->travel(4)->days();
        $this->actingAs($this->owner);
        foreach ([$absent, $notice] as $id) {
            $this->flushHeaders()->post("/app/al-noor/communication/outbox/{$this->sms($id)->batch_id}/retry")->assertRedirect();
        }
        $this->assertSame(['failed', 'queued'], [$this->sms($absent)->status, $this->sms($notice)->status]);
        $this->assertSame([$notice], $this->collect($token));
    }

    /* ------------------------------------------------------------ A2: the phone is off */

    public function test_a2_phone_off_for_6_hours_then_every_sms_is_sent_once(): void
    {
        $this->useFirebase();
        $token = $this->pair('Off', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        $this->withoutDefer();
        $ids = $this->queueSms(14);
        $this->minutesPass(360);
        $this->assertArrayNotHasKey('failed', $this->statuses());

        $carried = array_filter($this->pushes, fn ($p) => $p['data']['type'] === 'sms_jobs');
        $this->assertCount(2, $carried, 'two unanswered wake-ups with SMS inside, then only plain ones');
        $this->assertSame('sms_wake', end($this->pushes)['data']['type']);
        $this->assertSame(['queued' => 14], $this->statuses(), 'they wait for the phone');

        // Switched on: it collects them itself.
        $sent = [];
        while ($got = $this->collect($token)) {
            $this->report($token, $got, 'sent');
            $sent = [...$sent, ...$got];
        }
        sort($sent);
        $this->assertSame($ids, $sent);
        $this->assertSame([1], $this->inTenant(fn () => Message::query()->distinct()->pluck('attempts')->all()), 'one real try each');
    }

    public function test_a2_a_wake_up_the_phone_never_answered_is_not_an_attempt(): void
    {
        $this->useFirebase();
        $this->pair('Off', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32)), 'last_seen_at' => now()->subHour()]);
        [$id] = $this->queueSms(1);
        $this->travel(2)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertSame('sending', $this->sms($id)->status);
        $this->assertSame(0, $this->sms($id)->attempts);
    }

    public function test_a2_the_minute_check_slows_down_for_a_silent_phone_and_any_contact_resets_it(): void
    {
        $this->useFirebase();
        $token = $this->pair('Silent', ['push_token' => 'tok', 'last_seen_at' => now()->subHour(), 'woken_at' => now()]);
        $this->queueSms(1); // no key: only plain wake-ups
        $this->minutesPass(60);
        $this->assertSame([1, 3, 8, 23, 38, 53], array_column($this->pushes, 'at'));

        foreach (['heartbeat' => [], 'report' => ['results' => [['id' => 1, 'status' => 'delivered']]]] as $path => $body) {
            $this->api($token, $path, $body)->assertOk();
            $this->pushes = [];
            $from = (int) $this->start->diffInMinutes(now());
            $this->minutesPass(10);
            $this->assertSame([1, 3, 8], array_map(fn ($p) => $p['at'] - $from, $this->pushes), "after a {$path}");
        }
    }

    public function test_a2_when_google_is_down_the_phone_is_not_treated_as_silent(): void
    {
        $this->useFirebase();
        $this->pair('Fine', ['push_token' => 'tok', 'last_seen_at' => now()->subHour(), 'woken_at' => now()]);
        $this->queueSms(1);
        $this->googleSays = ['', 503];
        $this->minutesPass(30);
        $this->googleSays = null;
        $this->minutesPass(1);
        $this->assertSame([31], array_column($this->pushes, 'at'));
    }

    public function test_a2_after_contact_sms_travel_inside_the_wake_up_again(): void
    {
        $this->useFirebase();
        $token = $this->pair('Back', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        $this->queueSms(1);
        $this->minutesPass(120);
        $this->assertSame('sms_wake', end($this->pushes)['data']['type']);
        $this->report($token, $this->collect($token), 'sent');
        $this->travel(2)->minutes();
        $this->queueSms(1);
        $this->minutesPass(2);
        $this->assertSame('sms_jobs', end($this->pushes)['data']['type']);
    }

    /** Several notices within a minute are several wake-ups; a phone that is busy sending is not a silent one. */
    public function test_a2_quick_wake_ups_after_each_other_do_not_count_as_unanswered(): void
    {
        $this->useFirebase();
        $this->withoutDefer();
        $this->pair('Busy', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        for ($i = 0; $i < 4; $i++) {
            $this->queueSms(1);
            $this->travel(10)->seconds();
        }
        $this->assertSame(['sms_jobs'], array_values(array_unique(array_column(array_column($this->pushes, 'data'), 'type'))));
        $this->assertCount(4, $this->pushes);
    }

    /** Such a phone sends from the wake-up but cannot answer. Plain wake-ups come only between, for an SMS it did not report. */
    public function test_a2_a_phone_whose_background_internet_is_blocked_still_gets_the_sms_inside(): void
    {
        $this->useFirebase();
        $this->pair('Data Saver', ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32)), 'device' => ['bg_data' => false]]);
        $this->queueSms(1);
        $this->minutesPass(150);
        $inside = array_column(array_filter($this->pushes, fn ($p) => $p['data']['type'] === 'sms_jobs'), 'at');
        $this->assertGreaterThanOrEqual(4, count($inside), 'inside again each time it is back in the queue, however often it was not answered');
        $this->assertSame('sms_jobs', $this->pushes[0]['data']['type']);
        $this->assertArrayNotHasKey('failed', $this->statuses());
    }

    /* ------------------------------------------------------------ B1: one refusal */

    public function test_b1_a_suspended_school_keeps_its_phone_connected(): void
    {
        $token = $this->pair();
        $this->school->forceFill(['status' => Institution::STATUS_SUSPENDED])->save();
        // 403, not 401: the installed app erases its connection on any 401.
        foreach (['heartbeat', 'jobs'] as $path) {
            $this->api($token, $path)->assertForbidden()->assertJsonPath('code', 'school_paused');
        }
        $this->school->forceFill(['status' => Institution::STATUS_ACTIVE])->save();
        $this->api($token, 'heartbeat')->assertOk()->assertJsonPath('school', 'Al-Noor School');
    }

    public function test_b1_only_a_removed_phone_is_told_so(): void
    {
        $token = $this->pair();
        $this->inTenant(fn () => SmsPhone::query()->delete());
        $this->api($token, 'heartbeat')->assertUnauthorized()->assertJsonPath('code', 'phone_removed');
    }

    public function test_b1_a_lost_authorization_header_does_not_disconnect_the_phone(): void
    {
        $this->pair();
        // The app always sends its key, so without one the hosting dropped it.
        $this->flushHeaders()->postJson('/api/v1/gateway/heartbeat')->assertForbidden()->assertJsonPath('code', 'key_missing');
    }

    /* ------------------------------------------------------------ B5: the Firebase address */

    public function test_b5_a_dead_address_is_replaced_within_one_heartbeat(): void
    {
        $this->useFirebase();
        $token = $this->pair('Old address', ['push_token' => 'dead', 'push_key' => base64_encode(random_bytes(32)), 'last_seen_at' => now()->subHour()]);
        $this->queueSms(1);
        $this->travel(2)->minutes();
        $this->googleSays = [['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404];
        app(SmsPhoneWaker::class)->sweep();
        $this->googleSays = null;
        $this->assertNull($this->inTenant(fn () => SmsPhone::query()->value('push_token')));
        $this->assertSame(['queued' => 1], $this->statuses(), 'its SMS is not stuck');

        // The phone sends the same dead address back: not kept, and it is told.
        $this->api($token, 'heartbeat', ['push_token' => 'dead'])->assertOk()->assertJsonPath('push_token_bad', true);
        $this->assertNull($this->inTenant(fn () => SmsPhone::query()->value('push_token')));
        // Its new one is taken.
        $this->api($token, 'heartbeat', ['push_token' => 'fresh'])->assertOk()->assertJsonPath('push_token_bad', false);
        $this->assertSame('fresh', $this->inTenant(fn () => SmsPhone::query()->value('push_token')));
    }

    /** The installed app sleeps only while can_wake is true, and it does not know push_token_bad. */
    public function test_b5_a_phone_that_cannot_be_woken_is_told_to_stay_on(): void
    {
        $this->useFirebase();
        $token = $this->pair('Old address', ['push_token' => 'dead', 'last_seen_at' => now()->subHour()]);
        $this->api($token, 'heartbeat')->assertJsonPath('can_wake', true);
        SmsPhone::forgetPushTokens(['dead']);
        foreach (['heartbeat' => ['push_token' => 'dead'], 'jobs' => []] as $path => $body) {
            $this->api($token, $path, $body)->assertOk()->assertJsonPath('push_token_bad', true)->assertJsonPath('can_wake', false);
        }
        $this->api($token, 'heartbeat', ['push_token' => 'fresh'])->assertJsonPath('push_token_bad', false)->assertJsonPath('can_wake', true);
    }

    public function test_b5_the_wake_up_test_on_the_website_remembers_a_dead_address_too(): void
    {
        $this->useFirebase();
        $token = $this->pair('Old address', ['push_token' => 'dead']);
        $this->googleSays = [['error' => ['code' => 404, 'details' => [['errorCode' => 'UNREGISTERED']]]], 404];
        $id = $this->inTenant(fn () => SmsPhone::query()->value('id'));
        $this->actingAs($this->owner)->postJson("/app/al-noor/communication/sms-phones/{$id}/wake-test")->assertUnprocessable();
        $this->api($token, 'heartbeat', ['push_token' => 'dead'])->assertJsonPath('push_token_bad', true);
    }

    public function test_b5_a_faulty_message_or_setting_does_not_erase_the_address(): void
    {
        $this->useFirebase();
        $this->pair('Good address', ['push_token' => 'good']);
        $this->queueSms(1);
        $invalid = fn (string $message, string $field) => [['error' => ['code' => 400, 'message' => $message, 'status' => 'INVALID_ARGUMENT', 'details' => [
            ['errorCode' => 'INVALID_ARGUMENT'], ['fieldViolations' => [['field' => $field, 'description' => $message]]],
        ]]], 400];
        $kept = fn () => $this->inTenant(fn () => SmsPhone::query()->value('push_token'));
        $sweep = function () {
            $this->travel(20)->minutes();
            app(SmsPhoneWaker::class)->sweep();
        };

        $this->googleSays = $invalid('Android message is too big', 'message.data');
        $sweep();
        $this->assertSame('good', $kept(), 'a message that is too big');
        // A wrong Firebase project answers 404 as well, but says nothing about the address.
        $this->googleSays = [['error' => ['code' => 404, 'message' => 'Requested entity was not found.', 'status' => 'NOT_FOUND']], 404];
        $sweep();
        $this->assertSame('good', $kept(), 'a wrong project');

        $this->googleSays = $invalid('The registration token is not a valid FCM registration token', 'message.token');
        $sweep();
        $this->assertNull($kept(), 'this one is about the address');
    }
}
