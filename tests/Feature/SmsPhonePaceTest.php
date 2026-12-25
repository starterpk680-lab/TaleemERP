<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsPhoneWaker;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * SMS phone, A4: Android lets one app send about 30 SMS parts in 30 minutes. Above that it asks a
 * question on the screen, and nobody is there to answer. The website hands out no more than 28,
 * so this also protects app versions that do not count themselves.
 */
class SmsPhonePaceTest extends TestCase
{
    private const LIMIT = "Android's SMS limit was reached. Allow unlimited SMS for TaleemERP SMS.";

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

    /* ------------------------------------------------------------ never above the limit */

    public function test_100_long_urdu_sms_never_pass_androids_limit_and_none_fails(): void
    {
        $phone = $this->pair();
        $this->queueSms(100, self::URDU);
        $this->assertSame(3, MessagingService::segments(self::URDU));
        $sent = []; // [minute, parts]: what Android itself counts
        $hits = 0;
        for ($minute = 0; $minute < 9 * 60; $minute += 2) {
            foreach ($this->jobs($phone) as $job) {
                $inWindow = array_sum(array_map(fn ($s) => $s[0] > $minute - 30 ? $s[1] : 0, $sent));
                if ($inWindow + $job['segments'] > 30) {
                    $hits++;
                    $this->report($phone, [$job['id']], 'retry', ['error' => self::LIMIT]);

                    continue;
                }
                $sent[] = [$minute, $job['segments']];
                $this->report($phone, [$job['id']], 'sent');
            }
            $this->travel(2)->minutes();
        }
        $this->assertSame(0, $hits, 'Android never had to ask');
        $this->assertCount(100, $sent, 'every SMS once');
        $this->assertSame(['sent' => 100], $this->statuses());
    }

    public function test_sms_the_phone_holds_or_failed_count_too(): void
    {
        $phone = $this->pair();
        $this->queueSms(60);
        $first = array_column($this->jobs($phone), 'id');
        $this->assertCount(20, $first);
        $this->assertCount(8, $this->jobs($phone), 'the 20 it still holds count');
        $this->report($phone, $first, 'failed', ['error' => 'The SIM could not send it']);
        $this->assertSame([], $this->jobs($phone), 'Android counted the failed ones as well');
        $this->travel(31)->minutes();
        $this->assertCount(20, $this->jobs($phone));
    }

    public function test_a_long_sms_waits_until_it_fits_and_keeps_its_place(): void
    {
        $phone = $this->pair();
        $this->queueSms(27);
        $this->assertSame(27, $this->sendAll($phone));
        $this->queueSms(1, self::URDU);
        $this->queueSms(1);
        $this->assertSame([], $this->jobs($phone));
        $this->travel(31)->minutes();
        $this->assertSame([3, 1], array_column($this->jobs($phone), 'segments'));
    }

    public function test_wake_ups_carry_no_more_than_the_limit_and_stop_until_there_is_room(): void
    {
        $this->useFirebase();
        $phone = $this->pair(extra: ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        $this->queueSms(60);
        $this->app->terminate();
        for ($i = 0; $i < 15; $i++) {
            $this->travel(61)->seconds();
            app(SmsPhoneWaker::class)->sweep();
            $held = $this->inTenant(fn () => Message::query()->where('status', 'sending')->pluck('id')->all());
            if ($held) {
                $this->report($phone, $held, 'sent');
            }
        }
        $this->assertSame(28, $this->statuses()['sent']);
        $before = count($this->pushes);
        $this->travel(5)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertCount($before, $this->pushes, 'no wake-up for nothing');
        $this->travel(20)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertGreaterThan($before, count($this->pushes));
        $this->assertSame('sms_jobs', end($this->pushes)['type']);
    }

    /* ------------------------------------------------------------ the limit itself */

    public function test_limit_waits_30_minutes_and_is_never_a_failure(): void
    {
        $a = $this->pair('A');
        $this->queueSms(5);
        for ($i = 0; $i < 6; $i++) { // far more than the 3 tries of other problems
            $ids = array_column($this->jobs($a), 'id');
            $this->assertCount(5, $ids);
            $this->report($a, [$ids[0]], 'retry', ['reason' => 'limit', 'error' => self::LIMIT]);
            $this->report($a, array_slice($ids, 1), 'not_tried');
            $this->travel(29)->minutes();
            $this->assertSame([], $this->jobs($a), 'the whole phone waits, not only that SMS');
            $this->travel(2)->minutes();
        }
        $this->assertSame(['queued' => 5], $this->statuses());
        $this->assertSame(0, $this->inTenant(fn () => (int) Message::query()->max('attempts')));
    }

    public function test_another_phone_takes_over_when_one_reached_the_limit(): void
    {
        $a = $this->pair('A');
        $b = $this->pair('B');
        $this->queueSms(5);
        $ids = array_column($this->jobs($a), 'id');
        $this->report($a, $ids, 'retry', ['error' => self::LIMIT]); // the app schools have now: no reason
        $this->assertSame($ids, array_column($this->jobs($b), 'id'));
    }

    /* ------------------------------------------------------------ an app that counts itself */

    public function test_the_phones_own_count_and_raised_speed_are_used(): void
    {
        $phone = $this->pair();
        $this->queueSms(100);
        $this->assertCount(4, $this->jobs($phone, ['parts' => 4]));
        $this->assertSame([], $this->jobs($phone, ['parts' => 0]));
        $this->api($phone, 'heartbeat', ['sms_pace' => 60])->assertOk();
        $this->assertCount(20, $this->jobs($phone, ['parts' => 56]));
        $this->assertSame(36, $this->sendAll($phone), 'without its count the website uses the raised speed: 60 minus 24');
        $this->api($phone, 'heartbeat', ['sms_pace' => 5000])->assertStatus(422);
    }

    public function test_the_phone_can_say_how_long_it_has_to_wait(): void
    {
        $this->useFirebase();
        $phone = $this->pair(extra: ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        $this->queueSms(3);
        $ids = array_column($this->jobs($phone), 'id');
        $this->api($phone, 'report', ['wait_seconds' => 600, 'results' => array_map(fn ($id) => ['id' => $id, 'status' => 'not_tried'], $ids)])->assertOk();
        $this->pushes = [];
        $this->travel(9)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertSame([], $this->pushes);
        $this->assertSame([], $this->jobs($phone));
        $this->travel(2)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertCount(1, $this->pushes);
    }

    /* ------------------------------------------------------------ saying so */

    public function test_phone_and_website_say_sending_slowly_and_when_it_is_done(): void
    {
        $phone = $this->pair();
        $this->queueSms(10);
        $this->api($phone, 'heartbeat')->assertOk()->assertJson(['paced' => false, 'done_about_label' => null]);
        $batch = $this->queueSms(90);
        $this->sendAll($phone); // 28 now; 72 left: 10:30, 11:00, 11:30
        $this->api($phone, 'heartbeat')->assertOk()->assertJson(['waiting' => 72, 'paced' => true, 'done_about_label' => '11:35 AM']);
        $text = 'Sending slowly: 72 waiting, done at about 11:35 AM';
        $this->actingAs($this->owner)->get($this->tenantPath('communication/sms-settings'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('providers.0.slow', $text)->where('providers.0.phones.0.pace', 28));
        $this->get($this->tenantPath("communication/outbox/{$batch->id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('slow', $text));
    }

    public function test_the_estimate_knows_two_phones_night_hours_and_the_daily_limit(): void
    {
        $this->pair('A');
        $this->queueSms(112); // 4 times 28: 10:00, 10:30, 11:00, 11:30
        $label = fn () => $this->api('gw_'.str_pad(md5('A'), 48, 'x'), 'heartbeat')->json('done_about_label');
        $this->assertSame('11:35 AM', $label());
        $this->pair('B');
        $this->assertSame('10:35 AM', $label());
        $this->inTenant(fn () => SmsPhone::query()->where('name', 'B')->delete());
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '10:45', 'quiet_to' => '14:00']])->save());
        $this->assertSame('2:35 PM', $label());
        $this->inTenant(fn () => $this->provider->forceFill(['config' => []])->save());
        $this->inTenant(fn () => SmsPhone::query()->update(['daily_limit' => 50]));
        $this->assertStringEndsWith('AM on 30 Dec', $label(), '50 today, 50 tomorrow, 12 the day after');
        $this->inTenant(fn () => SmsPhone::query()->update(['daily_limit' => 60]));
        $this->assertStringEndsWith('AM tomorrow', $label());
    }

    /* ------------------------------------------------------------ warning before a large send */

    private function preview(int $people): array
    {
        $numbers = implode("\n", array_map(fn ($i) => '0300 222'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), range(1, $people)));

        return $this->actingAs($this->owner)->postJson($this->tenantPath('communication/preview'), ['audience' => ['type' => 'custom', 'numbers' => $numbers], 'body' => 'School is closed tomorrow.'])->assertOk()->json();
    }

    public function test_a_send_of_more_than_an_hour_is_announced_before(): void
    {
        $this->pair();
        $this->assertNull($this->preview(60)['slow'], '10:00, 10:30, 11:00: an hour');
        $slow = $this->preview(140)['slow'];
        $this->assertStringContainsString('12:05 PM', $slow);
        $this->assertStringContainsString('second phone', $slow);
        $this->assertStringContainsString('SMS company', $slow);
        $this->queueSms(56);
        $this->assertNotNull($this->preview(60)['slow'], 'SMS already waiting go first');
        $this->pair('B');
        $this->pair('C');
        $this->assertNull($this->preview(60)['slow']);
    }

    public function test_an_sms_company_has_no_such_warning(): void
    {
        $this->inTenant(fn () => $this->provider->forceFill(['driver' => 'http'])->save());
        $this->assertNull($this->preview(300)['slow']);
    }

    public function test_more_than_the_phone_can_send_in_three_days_is_said_plainly(): void
    {
        $this->pair();
        $this->inTenant(fn () => SmsPhone::query()->update(['daily_limit' => 50]));
        $this->assertStringContainsString('3 days', $this->preview(400)['slow']);
    }

    public function test_a_notice_can_be_checked_before_it_is_posted(): void
    {
        $this->actingAs($this->owner)->get($this->tenantPath('notices'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('smsReady', true)->where('smsStart', fn ($s) => str_contains($s, '{')));
    }

    private function tenantPath(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }
}
