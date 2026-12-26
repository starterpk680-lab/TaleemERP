<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Communication\UserNotification;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsPhoneAlerts;
use App\Modules\Communication\SmsPhoneSelfTest;
use App\Modules\Communication\SmsPhoneWaker;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * SMS phone, part 4 of the brief on the website: tell people the truth. One alert when SMS wait and
 * the phone is silent, a clear status, a daily self-test, and wake-ups that Android delays.
 */
class SmsPhoneHealthTest extends TestCase
{
    /** Between 135 and 201 Urdu letters: 3 parts. */
    private const URDU = 'السلام علیکم محترم والدین، آپ کے بچے کی فیس واجب الادا ہے۔ براہ کرم جلد از جلد ادا کریں تاکہ پڑھائی جاری رہے۔ شکریہ، النور پبلک سکول، لاہور۔ مزید معلومات کے لیے دفتر سے رابطہ کریں۔';

    private Institution $school;

    private User $owner;

    private MessageProvider $provider;

    /** @var list<array<string, string>> */
    private array $pushes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->travelTo(Carbon::parse('2026-12-28 10:00', 'Asia/Karachi')->utc());
        $this->provider = $this->inTenant(fn () => MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'School phone', 'is_active' => true, 'config' => []]));
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function pair(string $name = 'Infinix Hot 40', array $extra = []): string
    {
        $token = 'gw_'.str_pad(md5($name), 48, 'x');
        $this->inTenant(fn () => (new SmsPhone(['provider_id' => $this->provider->id, 'name' => $name, 'device' => [], 'sims' => [], 'daily_limit' => 1000]))
            ->forceFill(['token_hash' => SmsPhone::hashToken($token), 'last_seen_at' => now(), ...$extra])->save());

        return $token;
    }

    private function api(string $token, string $path, array $data = []): TestResponse
    {
        return $this->flushHeaders()->withToken($token)->postJson("/api/v1/gateway/{$path}", $data);
    }

    /** @return list<array<string, mixed>> */
    private function jobs(string $token, array $data = []): array
    {
        return $this->api($token, 'jobs', ['limit' => 20, ...$data])->assertOk()->json('jobs');
    }

    /** Everything the phone may have now, reported as sent. @return int parts */
    private function sendAll(string $token, array $data = []): int
    {
        $parts = 0;
        while ($jobs = $this->jobs($token, $data)) {
            $parts += array_sum(array_column($jobs, 'segments'));
            $this->report($token, array_column($jobs, 'id'), 'sent');
        }

        return $parts;
    }

    private function report(string $token, array $ids, string $status, array $more = []): TestResponse
    {
        return $this->api($token, 'report', ['results' => array_map(fn ($id) => ['id' => $id, 'status' => $status, ...$more], $ids)])->assertOk();
    }

    private function queueSms(int $count, string $body = 'Notice', string $source = 'bulk'): MessageBatch
    {
        return $this->inTenant(fn () => app(MessagingService::class)->queue('Notice', 'sms', array_map(fn ($i) => ['to' => '0300 111'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'body' => $body], range(1, $count)), $this->owner, $source));
    }

    /** @return array<string, int> */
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
        Http::fake(['fcm.googleapis.com/*' => function ($request) {
            $this->pushes[] = $request['message']['data'];

            return Http::response(['name' => 'projects/taleem-test/messages/1']);
        }, '*' => Http::response('', 500)]);
    }

    /** A phone that sleeps and can be woken. */
    private function sleeper(string $name = 'Infinix Hot 40', array $extra = []): string
    {
        $this->useFirebase();

        return $this->pair($name, ['push_token' => "tok-{$name}", ...$extra]);
    }

    /** One minute of the website's own clockwork. */
    private function minutes(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->travel(60)->seconds();
            app(SmsPhoneWaker::class)->sweep();
            app(SmsPhoneAlerts::class)->run();
        }
    }

    /** @return list<array{user: int, title: string, body: string}> */
    private function alerts(): array
    {
        return $this->inTenant(fn () => UserNotification::query()->where('type', 'sms_phone')->orderBy('id')->get()->map(fn ($n) => ['user' => $n->user_id, 'title' => $n->title, 'body' => $n->body])->all());
    }

    private function card(int $i = 0): array
    {
        $card = [];
        $this->actingAs($this->owner)->get($this->tenantPath('communication/sms-settings'))->assertOk()->assertInertia(function (AssertableInertia $p) use (&$card, $i) {
            $card = $p->toArray()['props']['providers'][0]['phones'][$i];
        });

        return $card;
    }

    /* ------------------------------------------------------------ C1: alert */

    public function test_the_owner_hears_once_when_sms_wait_and_the_phone_is_silent_and_once_when_it_works_again(): void
    {
        $phone = $this->sleeper();
        $this->minutes(30); // nothing waits: nothing to say
        $this->queueSms(12);
        $this->minutes(14);
        $this->assertSame([], $this->alerts());
        $this->minutes(120);
        $this->assertCount(1, $this->alerts(), 'one for the whole incident');
        $a = $this->alerts()[0];
        $this->assertSame($this->owner->id, $a['user']);
        $this->assertStringContainsString('12 SMS', $a['body']);
        $this->assertStringContainsString('since 10:30 AM', $a['body']);
        $this->assertStringContainsString('switched off', $a['body']);
        $this->assertStringContainsString('open the TaleemERP SMS app', $a['body']);
        $this->api($phone, 'heartbeat')->assertOk();
        $this->minutes(3);
        $this->assertCount(2, $this->alerts());
        $this->assertStringContainsString('works again', $this->alerts()[1]['title']);
        $this->assertSame(0, $this->inTenant(fn () => Message::query()->where('body', 'like', '%SMS phone%')->count()), 'never through the SMS phone itself');
    }

    public function test_an_always_on_phone_without_wake_ups_is_noticed_too(): void
    {
        $this->pair();
        $this->queueSms(3);
        $this->minutes(17);
        $this->assertCount(1, $this->alerts());
    }

    public function test_no_alert_when_waiting_is_on_purpose(): void
    {
        // At the limit: the phone sleeps until there is room.
        $phone = $this->sleeper();
        $this->queueSms(60);
        $this->sendAll($phone);
        $this->minutes(29);
        $this->assertSame([], $this->alerts(), 'limit');
        // Paused by the school.
        $this->inTenant(fn () => SmsPhone::query()->update(['paused' => true]));
        $this->minutes(60);
        $this->assertSame([], $this->alerts(), 'paused');
        // Night: SMS wait until the morning, and the phone then gets 15 minutes.
        $this->inTenant(fn () => SmsPhone::query()->update(['paused' => false]));
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '11:00', 'quiet_to' => '14:00']])->save());
        $this->travelTo(Carbon::parse('2026-12-28 13:00', 'Asia/Karachi')->utc());
        $this->minutes(70);
        $this->assertSame([], $this->alerts(), 'night');
        $this->minutes(12);
        $this->assertCount(1, $this->alerts());
    }

    public function test_one_working_phone_is_enough(): void
    {
        $this->sleeper('A');
        $b = $this->pair('B');
        $this->queueSms(5);
        for ($i = 0; $i < 20; $i++) {
            $this->api($b, 'heartbeat')->assertOk();
            $this->minutes(1);
        }
        $this->assertSame([], $this->alerts());
    }

    public function test_a_phone_that_comes_and_goes_does_not_flood_the_owner(): void
    {
        $phone = $this->sleeper();
        $this->queueSms(5);
        for ($i = 0; $i < 4; $i++) {
            $this->minutes(25);
            $this->api($phone, 'heartbeat')->assertOk();
        }
        $this->minutes(1);
        $this->assertCount(2, $this->alerts());
    }

    public function test_sms_waiting_without_any_phone(): void
    {
        $this->queueSms(5);
        $this->minutes(17);
        $this->assertCount(1, $this->alerts());
        $this->assertStringContainsString('No phone is connected', $this->alerts()[0]['body']);
    }

    public function test_the_likely_reason_is_said(): void
    {
        $phone = $this->sleeper();
        $this->api($phone, 'heartbeat', ['battery' => 6, 'charging' => false])->assertOk();
        $this->queueSms(5);
        $this->minutes(25);
        $this->assertStringContainsString('battery was at 6%', $this->alerts()[0]['body']);
    }

    /* ------------------------------------------------------------ C2, C3: status */

    public function test_the_status_is_clear_and_asleep_and_ready_needs_an_answered_wake_up(): void
    {
        $phone = $this->sleeper();
        $this->api($phone, 'heartbeat')->assertOk()->assertJson(['wake_ok' => null]);
        $this->assertSame('connected', $this->card()['status']);
        $this->travel(10)->minutes();
        $c = $this->card();
        $this->assertSame('unconfirmed', $c['status'], 'never woken yet');
        $this->assertSame('Not confirmed since 28 Dec, 10:00 AM', $c['status_label']);

        // Woken, and it answers within a minute.
        $this->queueSms(1);
        $this->travel(61)->seconds();
        app(SmsPhoneWaker::class)->sweep();
        $this->travel(20)->seconds();
        $this->sendAll($phone);
        $this->api($phone, 'heartbeat')->assertJson(['wake_ok' => true, 'wake_ok_label' => '28 Dec, 10:11 AM']);
        $this->travel(10)->minutes();
        $this->assertSame('ready', $this->card()['status']);

        // Woken, and it does not answer.
        $this->queueSms(1);
        $this->minutes(7);
        $this->assertSame('unconfirmed', $this->card()['status']);
        $this->assertSame('Not confirmed since 28 Dec, 10:11 AM', $this->card()['status_label']);
        $this->minutes(12);
        $this->assertSame('not_answering', $this->card()['status']);

        // Someone opens the app much later: that is no answer to the wake-up.
        $this->api($phone, 'heartbeat')->assertJson(['wake_ok' => false]);
        $this->travel(10)->minutes();
        $this->assertSame('unconfirmed', $this->card()['status']);
    }

    public function test_the_other_statuses(): void
    {
        $phone = $this->sleeper();
        $this->api($phone, 'heartbeat', ['sms_allowed' => false])->assertOk();
        $this->assertSame('blocked', $this->card()['status']);
        $this->api($phone, 'heartbeat', ['sms_allowed' => true, 'bg_data' => false])->assertOk();
        $this->assertSame('blocked', $this->card()['status']);
        $this->api($phone, 'heartbeat', ['bg_data' => true])->assertOk();
        $this->inTenant(fn () => SmsPhone::query()->update(['paused' => true]));
        $this->assertSame('paused', $this->card()['status']);
        $this->inTenant(fn () => SmsPhone::query()->update(['paused' => false, 'push_token' => null, 'last_seen_at' => now()->subMinutes(10)]));
        $this->assertSame('not_answering', $this->card()['status'], 'cannot be woken and does not ask');
    }

    /* ------------------------------------------------------------ C4: daily self-test */

    private function selfTests(int $minutes): void
    {
        for ($i = 0; $i < $minutes; $i += 5) {
            app(SmsPhoneSelfTest::class)->run();
            $this->travel(5)->minutes();
        }
    }

    public function test_a_daily_wake_up_without_sms_is_recorded_with_its_speed(): void
    {
        $phone = $this->sleeper();
        $this->selfTests(290); // until 2:50 PM
        $this->assertSame([], $this->pushes);
        $this->travelTo(Carbon::parse('2026-12-28 15:00', 'Asia/Karachi')->utc());
        app(SmsPhoneSelfTest::class)->run();
        app(SmsPhoneSelfTest::class)->run();
        $this->assertCount(1, $this->pushes, 'once a day');
        $this->assertSame('sms_wake', $this->pushes[0]['type']);
        $this->travel(8)->seconds();
        $this->api($phone, 'heartbeat')->assertOk(); // the app schools have now: any contact is the answer
        $today = last($this->card()['checks']);
        $this->assertSame(['28 Dec', 'ok', 8], [$today['day'], $today['state'], $today['seconds']]);

        // Next day no answer; the day after an answer after 20 minutes.
        $this->travelTo(Carbon::parse('2026-12-29 15:00', 'Asia/Karachi')->utc());
        app(SmsPhoneSelfTest::class)->run();
        $this->travelTo(Carbon::parse('2026-12-30 15:00', 'Asia/Karachi')->utc());
        app(SmsPhoneSelfTest::class)->run();
        $this->travel(20)->minutes();
        $this->api($phone, 'heartbeat')->assertOk();
        $checks = $this->card()['checks'];
        $this->assertCount(14, $checks);
        $this->assertSame(['none', 'ok', 'missed', 'late'], array_column(array_slice($checks, -4), 'state'));
    }

    public function test_an_app_that_names_the_wake_up_must_name_this_one(): void
    {
        $phone = $this->sleeper();
        $this->travelTo(Carbon::parse('2026-12-28 15:00', 'Asia/Karachi')->utc());
        app(SmsPhoneSelfTest::class)->run();
        $check = $this->pushes[0]['check'];
        $this->travel(10)->seconds();
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => 3, 'lowered' => 0]])->assertOk(); // its normal check-in
        $this->travel(6)->minutes();
        $this->assertSame('missed', last($this->card()['checks'])['state']);
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => 4, 'lowered' => 0], 'wake_check' => (int) $check])->assertOk();
        $this->assertSame('late', last($this->card()['checks'])['state']);
    }

    public function test_the_self_test_keeps_sending_hours_and_waits_for_sms(): void
    {
        $this->sleeper();
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '14:00', 'quiet_to' => '16:00']])->save());
        $this->travelTo(Carbon::parse('2026-12-28 15:00', 'Asia/Karachi')->utc());
        $this->selfTests(60);
        $this->assertSame([], $this->pushes);
        app(SmsPhoneSelfTest::class)->run();
        $this->assertCount(1, $this->pushes, '4 PM');
        $this->travelTo(Carbon::parse('2027-01-20 16:00', 'Asia/Karachi')->utc());
        app(SmsPhoneSelfTest::class)->run();
        $this->assertSame(1, \DB::table('sms_phone_checks')->count(), 'older than 14 days: gone');
    }

    /* ------------------------------------------------------------ B6: delayed wake-ups */

    public function test_wake_ups_that_android_delays_are_shown_when_it_happens_often(): void
    {
        $phone = $this->sleeper();
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => 20, 'lowered' => 2]])->assertOk();
        $this->assertFalse($this->card()['wakes_delayed']);
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => 20, 'lowered' => 9]])->assertOk();
        $this->assertTrue($this->card()['wakes_delayed']);
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => 2, 'lowered' => 2]])->assertOk();
        $this->assertFalse($this->card()['wakes_delayed'], 'too few to say');
        $this->api($phone, 'heartbeat', ['wakes' => ['total' => -1, 'lowered' => 2]])->assertStatus(422);
    }

    private function tenantPath(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }
}
