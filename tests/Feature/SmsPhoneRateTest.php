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
 * SMS settings: how many people may get an SMS from one phone in an hour or a minute.
 * It can only make the phone slower than Android's limit, never faster.
 */
class SmsPhoneRateTest extends TestCase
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

    private function rate(?int $count, ?string $unit): void
    {
        $id = $this->inTenant(fn () => SmsPhone::query()->value('id'));
        $this->actingAs($this->owner)->put($this->tenantPath("communication/sms-phones/{$id}"), ['rate_count' => $count, 'rate_unit' => $unit])->assertSessionHasNoErrors();
    }

    /** The phone asks every [step] seconds for [seconds]. @return list<int> the second each SMS was sent */
    private function runPhone(string $token, int $seconds, int $step, array $data = []): array
    {
        $sent = [];
        for ($t = 0; $t < $seconds; $t += $step) {
            $jobs = $this->jobs($token, $data);
            if ($jobs) {
                $this->report($token, array_column($jobs, 'id'), 'sent');
                array_push($sent, ...array_fill(0, count($jobs), $t));
            }
            $this->travel($step)->seconds();
        }

        return $sent;
    }

    private function mostIn(array $sent, int $seconds): int
    {
        return max([0, ...array_map(fn ($t) => count(array_filter($sent, fn ($s) => $s >= $t && $s < $t + $seconds)), $sent)]);
    }

    public function test_ten_an_hour_is_never_passed_and_all_go_out(): void
    {
        $phone = $this->pair();
        $this->rate(10, 'hour');
        $this->queueSms(30);
        $sent = $this->runPhone($phone, 3 * 3600, 120);
        $this->assertCount(30, $sent);
        $this->assertSame(10, $this->mostIn($sent, 3600));
        $this->assertSame(['sent' => 30], $this->statuses());
    }

    public function test_six_a_minute_goes_out_evenly(): void
    {
        $phone = $this->pair();
        $this->rate(6, 'minute');
        $this->queueSms(24);
        $sent = $this->runPhone($phone, 300, 5);
        $this->assertCount(24, $sent);
        $this->assertLessThanOrEqual(6, $this->mostIn($sent, 60));
        $this->assertLessThanOrEqual(2, $this->mostIn($sent, 15), 'not all in the first seconds of a minute');
    }

    public function test_it_counts_people_not_parts(): void
    {
        $phone = $this->pair();
        $this->rate(5, 'hour');
        $this->queueSms(8, self::URDU);
        $this->assertCount(5, $this->jobs($phone), '5 people, 15 parts');
    }

    public function test_the_apps_own_count_does_not_go_around_it(): void
    {
        $phone = $this->pair();
        $this->rate(5, 'hour');
        $this->queueSms(20);
        $this->assertCount(5, $this->jobs($phone, ['parts' => 28]));
        $this->assertSame([], $this->jobs($phone, ['parts' => 23]));
    }

    public function test_wake_ups_carry_no_more_and_stop_until_there_is_room(): void
    {
        $this->useFirebase();
        $phone = $this->pair(extra: ['push_token' => 'tok', 'push_key' => base64_encode(random_bytes(32))]);
        $this->rate(4, 'hour');
        $this->queueSms(9);
        $this->travel(61)->seconds();
        app(SmsPhoneWaker::class)->sweep();
        $held = fn () => $this->inTenant(fn () => Message::query()->where('status', 'sending')->pluck('id')->all());
        $this->assertCount(4, $held());
        $this->report($phone, $held(), 'sent');
        $before = count($this->pushes);
        $this->travel(30)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertCount($before, $this->pushes);
        $this->travel(31)->minutes();
        app(SmsPhoneWaker::class)->sweep();
        $this->assertCount(4, $held());
    }

    public function test_it_can_only_be_slower_than_androids_limit(): void
    {
        $phone = $this->pair();
        $id = $this->inTenant(fn () => SmsPhone::query()->value('id'));
        $put = fn (array $d) => $this->actingAs($this->owner)->put($this->tenantPath("communication/sms-phones/{$id}"), $d);
        $put(['rate_count' => 100, 'rate_unit' => 'hour'])->assertSessionHasErrors('rate_count');
        $put(['rate_count' => 29, 'rate_unit' => 'minute'])->assertSessionHasErrors('rate_count');
        $put(['rate_count' => 0, 'rate_unit' => 'hour'])->assertSessionHasErrors('rate_count');
        $put(['rate_count' => 5, 'rate_unit' => 'day'])->assertSessionHasErrors('rate_unit');
        $put(['rate_count' => 5])->assertSessionHasErrors('rate_unit');
        $this->rate(28, 'minute');
        $this->queueSms(60);
        $sent = $this->runPhone($phone, 1500, 5);
        $this->assertCount(28, $sent, "Android's limit stays");
        // A number above 28 that a test version of the app once reported does not count either.
        $this->rate(null, null);
        $this->api($phone, 'heartbeat', ['sms_pace' => 60])->assertOk();
        $this->assertSame([], $this->jobs($phone));
    }

    public function test_empty_switches_it_off(): void
    {
        $phone = $this->pair();
        $this->rate(5, 'hour');
        $this->rate(null, 'hour');
        $this->queueSms(20);
        $this->assertCount(20, $this->jobs($phone));
    }

    public function test_the_estimate_and_the_reason_follow_the_setting(): void
    {
        $phone = $this->pair();
        $this->rate(10, 'hour');
        $this->queueSms(30);
        $this->runPhone($phone, 5, 5);
        $this->api($phone, 'heartbeat')->assertOk()->assertJson(['waiting' => 20, 'paced' => true, 'paced_by' => 'school']);
        $this->actingAs($this->owner)->get($this->tenantPath('communication/sms-settings'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('providers.0.slow', fn ($t) => str_starts_with($t, 'Sending slowly: 20 waiting, done at about '))
                ->where('providers.0.slow_why', fn ($t) => str_contains($t, 'speed'))
                ->where('providers.0.phones.0.rate_count', 10)->where('providers.0.phones.0.rate_unit', 'hour'));
        $slow = $this->actingAs($this->owner)->postJson($this->tenantPath('communication/preview'), ['audience' => ['type' => 'custom', 'numbers' => "0300 2220001\n0300 2220002"], 'body' => 'School is closed tomorrow.'])->assertOk()->json('slow');
        $this->assertStringContainsString('10 SMS an hour', $slow);
        $this->assertStringContainsString('SMS settings', $slow);
        $this->assertStringNotContainsString('Android', $slow);
        $this->rate(null, null);
        $this->queueSms(60);
        $this->api($phone, 'heartbeat')->assertJson(['paced' => true, 'paced_by' => 'android']);
    }

    public function test_another_school_cannot_change_it(): void
    {
        $this->pair();
        $id = $this->inTenant(fn () => SmsPhone::query()->value('id'));
        [$other, $stranger] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($stranger)->put("/app/other/communication/sms-phones/{$id}", ['rate_count' => 1, 'rate_unit' => 'hour'])->assertNotFound();
    }

    private function tenantPath(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }
}
