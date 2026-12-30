<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Modules\Communication\Drivers\TaleemPhoneDriver;
use App\Modules\Communication\SmsPhoneWaker;
use App\Modules\Communication\SmsPushJobs;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * An SMS that travelled inside a wake-up and that the phone never reported must not wait for the
 * next SMS. The phone here does what the app version installed now does: a wake-up it cannot open
 * makes it ask for SMS every 5 seconds for 45 seconds, and then it sleeps.
 */
class SmsPhonePushedRetryTest extends TestCase
{
    private Institution $school;

    private MessageProvider $provider;

    private Carbon $start;

    private string $token = '';

    private string $key = '';

    /** The phone gets wake-ups, and has internet. */
    private bool $on = true;

    /** It can read the SMS inside a wake-up. */
    private bool $opens = false;

    /** Android does not let the app start on a wake-up with SMS inside: it keeps them, and sends them this many seconds later. */
    private int $startsLate = 0;

    /** @var array<int, int> SMS id => when the app will send it by itself */
    private array $kept = [];

    private bool $googleUp = true;

    /** Happens while the website waits for Google's answer. */
    private ?\Closure $whileGoogle = null;

    /** The next version of the app: it names the SMS it still has, and does not send a collected one again from a late wake-up. */
    private bool $tellsHeld = false;

    /** Seconds a wake-up is on its way. */
    private int $delay = 0;

    /** @var array<int, true> ids this phone was handed by /jobs */
    private array $collected = [];

    /** "Always on": it never sleeps. */
    private bool $alwaysOn = false;

    private int $awakeUntil = 0;

    private int $read = 0;

    /** @var array<int, int> SMS id => how often a parent got it */
    private array $texts = [];

    /** @var array<int, int> SMS id => seconds after the start */
    private array $sentAt = [];

    /** @var list<array<string, mixed>> results the phone has not reported yet */
    private array $outbox = [];

    /** @var list<array{at: int, type: string, data: array<string, string>}> */
    private array $pushes = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->start = Carbon::parse('2026-12-21 09:00:10', 'Asia/Karachi')->utc();
        $this->travelTo($this->start);
        $this->provider = $this->inTenant(fn () => MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'School phone', 'is_active' => true, 'config' => []]));
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::forever('fcm:access-token', 'test-access');
        Http::swap(new Factory);
        Http::fake(['fcm.googleapis.com/*' => function ($request) {
            ($this->whileGoogle)?->__invoke();
            if (! $this->googleUp) {
                return Http::response('', 503);
            }
            $this->pushes[] = ['at' => $this->seconds(), 'type' => $request['message']['data']['type'], 'data' => $request['message']['data']];

            return Http::response(['name' => 'projects/taleem-test/messages/1']);
        }, '*' => Http::response('', 500)]);
        $this->withoutDefer();
        $this->pair();
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function pair(array $extra = []): void
    {
        $this->token = 'gw_'.str_repeat('a', 48);
        $this->key = base64_encode(random_bytes(32));
        $this->inTenant(fn () => (new SmsPhone(['provider_id' => $this->provider->id, 'name' => 'Infinix', 'device' => [], 'sims' => []]))
            ->forceFill(['token_hash' => SmsPhone::hashToken($this->token), 'last_seen_at' => now()->subMinutes(20), 'push_token' => 'tok', 'push_key' => $this->key, ...$extra])->save());
    }

    private function phone(): SmsPhone
    {
        return $this->inTenant(fn () => SmsPhone::query()->sole());
    }

    private function sms(int $id): Message
    {
        return $this->inTenant(fn () => Message::query()->findOrFail($id));
    }

    private function seconds(): int
    {
        return (int) $this->start->diffInSeconds(now());
    }

    /** @return list<int> the minutes at which wake-ups of this type went out */
    private function minutesOf(string $type): array
    {
        return array_values(array_map(fn ($p) => intdiv($p['at'], 60), array_filter($this->pushes, fn ($p) => $p['type'] === $type)));
    }

    private function api(string $path, array $data = []): TestResponse
    {
        return $this->flushHeaders()->withToken($this->token)->postJson("/api/v1/gateway/{$path}", $data)->assertOk();
    }

    /** "Send test SMS" in SMS settings. Returns its id. */
    private function sendTest(): int
    {
        return $this->inTenant(function () {
            (new TaleemPhoneDriver($this->provider->fresh()))->send('03001234567', 'Test SMS');

            return (int) Message::query()->max('id');
        });
    }

    private function text(int $id): void
    {
        if (! isset($this->sentAt[$id])) { // the app's own list of sent SMS
            $this->texts[$id] = ($this->texts[$id] ?? 0) + 1;
            $this->sentAt[$id] = $this->seconds();
        }
        $this->outbox[] = ['id' => $id, 'status' => 'sent'];
    }

    /** One look of the app: new wake-ups, then its kept reports, then its question for SMS. */
    private function phoneDoes(): void
    {
        if (! $this->on) {
            $this->read = count($this->pushes); // Google drops them for this test

            return;
        }
        while (($push = $this->pushes[$this->read] ?? null) && $this->seconds() >= $push['at'] + $this->delay) {
            $this->read++;
            if ($push['type'] === 'sms_jobs' && $this->opens) {
                foreach (app(SmsPushJobs::class)->decrypt($this->key, $push['data']['n'], $push['data']['c'])['jobs'] as $job) {
                    if ($this->tellsHeld && isset($this->collected[$job['id']])) {
                        continue;
                    }
                    $this->kept[$job['id']] ??= $this->seconds() + $this->startsLate;
                }
                if ($this->startsLate) {
                    continue;
                }
            }
            $this->awakeUntil = $this->seconds() + 45;
        }
        // The app sends what it keeps before it asks for more, also when another wake-up started it.
        $awake = $this->alwaysOn || $this->seconds() < $this->awakeUntil;
        foreach ($this->kept as $id => $at) {
            if ($awake || $this->seconds() >= $at) {
                unset($this->kept[$id]);
                $this->text($id);
                $this->awakeUntil = max($this->awakeUntil, $this->seconds() + 5);
            }
        }
        if (! $this->alwaysOn && $this->seconds() >= $this->awakeUntil) {
            return;
        }
        do {
            if ($this->outbox) {
                $this->api('report', ['results' => $this->outbox]);
                $this->outbox = [];
            }
            $held = $this->tellsHeld ? ['held' => [...array_keys($this->kept), ...array_column($this->outbox, 'id')]] : [];
            $jobs = $this->api('jobs', ['limit' => 10, 'parts' => 28, ...$held])->json('jobs');
            foreach ($jobs as $job) {
                $this->collected[$job['id']] = true;
                $this->text($job['id']);
            }
        } while ($jobs);
    }

    /** Time passes in steps of 5 seconds; the website's cron runs at each full minute. */
    private function pass(int $seconds): void
    {
        for ($i = 0; $i < $seconds; $i += 5) {
            $this->phoneDoes();
            $this->travel(5)->seconds();
            if (now()->second === 0) {
                app(SmsPhoneWaker::class)->sweep();
                if (now()->minute % 5 === 0) {
                    SmsPushJobs::takeBackSilent();
                }
            }
        }
        $this->phoneDoes();
    }

    public function test_four_test_sms_3_minutes_apart_go_out_without_the_next_one_and_never_twice(): void
    {
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $id = $this->sendTest();
            $from = $this->seconds();
            $this->pass(175);
            $this->assertArrayHasKey($id, $this->sentAt, 'SMS '.($i + 1).' went out before the next one was written');
            $this->assertSame('sent', $this->sms($id)->status);
            // The first one shows that this phone cannot open them; the others need no second wake-up.
            $this->assertLessThanOrEqual($i === 0 ? 175 : 5, $this->sentAt[$id] - $from);
            $this->pass(5);
        }
        $this->pass(3600);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts, 'each SMS once');
        $this->assertSame(['sms_jobs', 'sms_wake', 'sms_wake', 'sms_wake', 'sms_wake'], array_column($this->pushes, 'type'), 'one retry, then only plain wake-ups; no more when all is sent');
        $this->assertSame(1, (int) $this->sms($ids[0])->attempts);
    }

    public function test_the_same_when_the_app_is_always_on(): void
    {
        $this->alwaysOn = true;
        $this->pass(60);
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $id = $this->sendTest();
            $this->pass(180);
            $this->assertArrayHasKey($id, $this->sentAt);
        }
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
        $this->assertCount(1, $this->minutesOf('sms_jobs'), 'after the first one it is known');
    }

    public function test_a_phone_that_opens_them_gets_no_second_wake_up(): void
    {
        $this->opens = true;
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $this->sendTest();
            $this->pass(180);
        }
        $this->pass(1800);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
        $this->assertSame(['sms_jobs', 'sms_jobs', 'sms_jobs', 'sms_jobs'], array_column($this->pushes, 'type'));
        $this->assertNull($this->phone()->plain_until);
    }

    public function test_without_any_report_it_is_retried_after_2_5_then_every_15_minutes(): void
    {
        $this->on = false;
        $id = $this->sendTest();
        $this->pass(28 * 60);
        $this->assertSame([0], $this->minutesOf('sms_jobs'));
        $this->assertSame([2, 7, 22], $this->minutesOf('sms_wake'), '2 minutes, 5 more, 15 more');
        $this->assertSame('sending', $this->sms($id)->status);
        $this->assertNull($this->phone()->plain_until, 'a silent phone may be off: that says nothing about the SMS inside');

        // Not reported for long: it goes back into the queue, and is still sent once.
        $this->pass(60 * 60);
        $this->on = true;
        $this->pass(16 * 60);
        $this->assertSame([$id => 1], $this->texts);
        $this->assertSame('sent', $this->sms($id)->status);
    }

    public function test_an_sms_the_phone_sent_but_could_not_report_is_not_sent_again(): void
    {
        $this->opens = true;
        $id = $this->sendTest();
        $push = $this->pushes[0]['data'];
        $this->on = false; // the SMS came through, the internet did not
        $this->pass(5);
        foreach (app(SmsPushJobs::class)->decrypt($this->key, $push['n'], $push['c'])['jobs'] as $job) {
            $this->text($job['id']);
        }
        $this->pass(3 * 60);
        $this->on = true;
        $this->pass(10 * 60);
        $this->assertSame([$id => 1], $this->texts);
        $this->assertSame('sent', $this->sms($id)->status);
        $this->assertNull($this->phone()->plain_until, 'it reported as soon as it could');
    }

    public function test_the_app_kept_the_sms_and_starts_late(): void
    {
        $this->opens = true;
        $this->startsLate = 600;
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $id = $this->sendTest();
            $this->pass(180);
            $this->assertArrayHasKey($id, $this->sentAt, 'the plain wake-up starts it');
        }
        $this->pass(3600);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
    }

    public function test_when_google_is_down_the_next_minute_tries_again(): void
    {
        $id = $this->sendTest();
        $this->pass(60);
        $this->googleUp = false;
        $this->pass(4 * 60);
        $this->assertArrayNotHasKey($id, $this->sentAt);
        $this->googleUp = true;
        $this->pass(65);
        $this->assertSame([$id => 1], $this->texts);
    }

    /** Internet comes and goes, wake-ups are opened or not, the app starts late or at once. */
    public function test_whatever_happens_each_sms_goes_out_exactly_once(): void
    {
        mt_srand(20261226);
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $this->on = mt_rand(1, 4) > 1;
            $this->opens = mt_rand(0, 1) === 1;
            $this->startsLate = [0, 0, 90, 400][mt_rand(0, 3)];
            if (mt_rand(1, 12) === 1) {
                $this->inTenant(fn () => SmsPhone::query()->update(['plain_until' => null]));
            }
            if (mt_rand(0, 2) > 0) {
                $ids[] = $this->sendTest();
            }
            $this->pass(5 * mt_rand(1, 60));
        }
        $this->on = true;
        $this->pass(3600);
        ksort($this->texts);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
        $this->assertSame(['sent'], $this->inTenant(fn () => Message::query()->distinct()->pluck('status')->all()));
    }

    public function test_plain_wake_ups_last_24_hours_then_the_sms_travel_inside_again(): void
    {
        $this->sendTest();
        $this->pass(3 * 60);
        $this->assertEqualsWithDelta(24 * 60, now()->diffInMinutes($this->phone()->plain_until), 2);
        $this->travel(23)->hours();
        $this->sendTest();
        $this->assertSame('sms_wake', end($this->pushes)['type']);
        $this->pass(60);
        $this->travel(2)->hours();
        $this->opens = true; // e.g. a new version of the app
        $id = $this->sendTest();
        $this->assertSame('sms_jobs', end($this->pushes)['type']);
        $this->pass(5 * 60);
        $this->assertSame(1, $this->texts[$id]);
        $this->assertTrue($this->phone()->plain_until->isPast());
    }

    /** It was off, and says hello at the very moment the website looks: its reports come a second later. */
    public function test_contact_of_this_moment_proves_nothing(): void
    {
        $this->on = false;
        $id = $this->sendTest();
        $this->pass(9 * 60);
        $this->api('heartbeat');
        app(SmsPhoneWaker::class)->sweep();
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($this->provider->id));
        $this->assertNull($this->phone()->plain_until);
        $this->assertSame([$id], array_column($this->api('jobs', ['limit' => 10, 'parts' => 28])->json('jobs'), 'id'));
        $this->assertNull($this->phone()->plain_until);
    }

    public function test_no_second_wake_up_when_it_would_be_useless(): void
    {
        $this->on = false;
        $id = $this->sendTest();
        $change = fn (string $model, int $key, array $with) => $this->inTenant(fn () => $model::query()->findOrFail($key)->forceFill($with)->save());
        $phone = $this->phone()->id;
        $this->travel(3)->minutes();
        foreach ([
            [SmsPhone::class, $phone, ['paused' => true], ['paused' => false]],
            [SmsPhone::class, $phone, ['push_token' => null], ['push_token' => 'tok']],
            [SmsPhone::class, $phone, ['limited_until' => now()->addMinutes(20)], ['limited_until' => null]],
            [Message::class, $id, ['expires_at' => now()->subMinute()], ['expires_at' => now()->addDay()]],
            [MessageProvider::class, $this->provider->id, ['config' => ['quiet_from' => '08:00', 'quiet_to' => '10:00']], ['config' => []]],
        ] as [$model, $key, $useless, $normal]) {
            $change($model, $key, $useless);
            app(SmsPhoneWaker::class)->sweep();
            $this->assertCount(1, $this->pushes, json_encode($useless));
            $change($model, $key, $normal);
        }
        app(SmsPhoneWaker::class)->sweep();
        $this->assertSame(['sms_jobs', 'sms_wake'], array_column($this->pushes, 'type'));
        app(SmsPhoneWaker::class)->sweep();
        $this->assertCount(2, $this->pushes, 'not again a moment later');
    }

    /** Only the phone that was given the SMS is woken for it, and only it changes to plain wake-ups. */
    public function test_another_phone_of_the_school_is_left_alone(): void
    {
        $other = $this->inTenant(function () {
            $p = (new SmsPhone(['provider_id' => $this->provider->id, 'name' => 'Second', 'device' => [], 'sims' => []]))
                ->forceFill(['token_hash' => SmsPhone::hashToken('gw_b'), 'last_seen_at' => now()->subHour(), 'push_token' => 'tok-2', 'push_key' => base64_encode(random_bytes(32))]);
            $p->save();

            return $p;
        });
        $id = $this->sendTest();
        $this->assertNotSame($other->id, $this->sms($id)->sms_phone_id);
        $before = count($this->pushes);
        $this->pass(175);
        $this->assertSame(1, count($this->pushes) - $before);
        $this->assertSame([$id => 1], $this->texts);
        $this->assertNull($other->fresh()->plain_until);
        $this->assertNotNull(SmsPhone::query()->withoutGlobalScopes()->find($this->sms($id)->sms_phone_id)->plain_until);
    }

    /* ------------------------------------------------------------ an app that says which SMS it has (`held`) */

    /** @return list<int> */
    private function ask(array $with, ?string $token = null): array
    {
        $this->token = $token ?? $this->token;

        return array_column($this->api('jobs', ['limit' => 10, ...$with])->json('jobs'), 'id');
    }

    private function secondPhone(): string
    {
        $token = 'gw_'.str_repeat('b', 48);
        $this->inTenant(fn () => (new SmsPhone(['provider_id' => $this->provider->id, 'name' => 'Second', 'device' => [], 'sims' => []]))
            ->forceFill(['token_hash' => SmsPhone::hashToken($token), 'last_seen_at' => now()->subHour()])->save());

        return $token;
    }

    public function test_held_four_test_sms_go_out_within_seconds_and_never_twice(): void
    {
        $this->tellsHeld = true;
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $id = $this->sendTest();
            $from = $this->seconds();
            $this->pass(180);
            $this->assertLessThanOrEqual(5, $this->sentAt[$id] - $from, 'SMS '.($i + 1));
        }
        $this->pass(3600);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
        $this->assertNotContains('sms_wake', array_column($this->pushes, 'type'), 'no second wake-up needed');
    }

    public function test_held_missing_sms_come_back_at_once_and_an_old_app_waits_two_minutes(): void
    {
        $id = $this->sendTest();
        $this->travel(3)->seconds();
        $this->assertSame([], $this->ask([]), 'an old app says nothing about it');
        $this->assertSame([], $this->ask(['held' => null]));
        $this->assertSame([], $this->ask(['held' => [$id]]), 'the phone has it');
        $this->assertSame([$id], $this->ask(['held' => []]));
        $this->assertSame('sending', $this->sms($id)->status);

        $this->travel(5)->minutes();
        $this->assertSame([], $this->ask(['held' => [$id]]), 'still there: not handed out again, however long it takes');
        $this->assertSame([$id], $this->ask([]), 'an old app gets it after two minutes');
    }

    public function test_held_what_the_phone_cannot_take_now_goes_back_into_the_queue(): void
    {
        $id = $this->sendTest();
        $this->assertSame([], $this->ask(['held' => [], 'parts' => 0]));
        $this->assertSame('queued', $this->sms($id)->status);
        $this->assertNull($this->sms($id)->sms_phone_id);

        $this->assertSame([$id], $this->ask(['held' => []]));
        $this->inTenant(fn () => SmsPhone::query()->update(['paused' => true]));
        $this->assertSame([], $this->ask(['held' => []]));
        $this->assertSame('queued', $this->sms($id)->status, 'also from a paused phone');
    }

    /** The wake-up may still reach the first phone, and that phone would send it: a second one must not get it before. */
    public function test_held_another_phone_gets_it_only_when_the_wake_up_can_no_longer_arrive(): void
    {
        [$first, $second] = [$this->token, $this->secondPhone()];
        $id = $this->sendTest();
        $this->assertSame([], $this->ask(['held' => [], 'parts' => 0], $first));
        $this->assertSame([], $this->ask(['held' => []], $second));
        $this->assertSame([$id], $this->ask(['held' => []], $first), 'the first phone gets it at once');
        $this->travel(SmsPushJobs::LIFETIME_SECONDS + 60)->seconds();
        $this->assertSame([], $this->ask(['held' => [], 'parts' => 0], $first));
        $this->assertSame([$id], $this->ask(['held' => []], $second));

        // Collected by the second phone, never inside a wake-up, and lost there: anyone may have it at once.
        $this->assertSame([], $this->ask(['held' => [], 'parts' => 0], $second));
        $this->assertSame([$id], $this->ask(['held' => []], $first));
    }

    public function test_held_an_sms_the_phone_has_is_not_handed_to_it_again_from_the_queue(): void
    {
        $id = $this->sendTest();
        $this->travel(31)->minutes();
        SmsPushJobs::takeBackSilent();
        $this->assertSame('queued', $this->sms($id)->status);
        $this->assertSame([], $this->ask(['held' => [$id]]));
        $this->api('report', ['results' => [['id' => $id, 'status' => 'sent']]]);
        $this->assertSame('sent', $this->sms($id)->status);
    }

    public function test_held_a_wake_up_google_refuses_does_not_take_back_what_the_phone_collected_meanwhile(): void
    {
        $this->googleUp = false;
        $got = [];
        $this->whileGoogle = function () use (&$got) {
            $this->whileGoogle = null;
            $this->travel(4)->seconds();
            $got = $this->ask(['held' => []]);
        };
        $id = $this->sendTest();
        $this->assertSame([$id], $got);
        $this->assertSame('sending', $this->sms($id)->status, 'the phone is sending it');
    }

    public function test_held_says_nothing_about_the_sms_of_another_phone(): void
    {
        [$first, $second] = [$this->token, $this->secondPhone()];
        $id = $this->sendTest();
        $this->assertSame([], $this->ask(['held' => []], $second));
        $this->assertSame('sending', $this->sms($id)->status);
        $this->assertNotSame([], $this->ask(['held' => ['x', null, -1, [1]]], $first), 'nonsense in the list is ignored');
    }

    public function test_held_whatever_happens_each_sms_goes_out_exactly_once(): void
    {
        mt_srand(58);
        $this->tellsHeld = true;
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $this->on = mt_rand(1, 4) > 1;
            $this->opens = mt_rand(0, 1) === 1;
            $this->alwaysOn = mt_rand(0, 3) === 0;
            $this->startsLate = [0, 0, 90, 400][mt_rand(0, 3)];
            $this->delay = [0, 0, 10, 300][mt_rand(0, 3)];
            if (mt_rand(0, 2) > 0) {
                $ids[] = $this->sendTest();
            }
            $this->pass(5 * mt_rand(1, 60));
        }
        [$this->on, $this->delay] = [true, 0];
        $this->pass(3600);
        ksort($this->texts);
        $this->assertSame(array_fill_keys($ids, 1), $this->texts);
        $this->assertSame(['sent'], $this->inTenant(fn () => Message::query()->distinct()->pluck('status')->all()));
    }
}
