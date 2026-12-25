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
use App\Modules\Communication\SmsExpiry;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A3 of the SMS gateway brief: how long an SMS may wait. Absence alerts until the end of the day, fee
 * reminders 3 days, others 24 hours, counting only the school's sending hours.
 */
class SmsExpiryTest extends TestCase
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

    /** Sending from 7 AM to 9 PM: 14 hours a day. */
    private function night(): void
    {
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '21:00', 'quiet_to' => '07:00']])->save());
    }

    private function expiry(string $source, int $count = 1): string
    {
        $batch = $this->queueSms($count, source: $source);

        return $this->inTenant(fn () => $batch->messages()->first()->expires_at)->setTimezone('Asia/Karachi')->format('j M H:i');
    }

    /* The clock starts on 28 Dec, 10:00 AM. */

    public function test_without_sending_hours_every_hour_counts(): void
    {
        $this->pair();
        $this->assertSame('29 Dec 00:00', $this->expiry('absent_alert'));
        $this->assertSame('31 Dec 10:00', $this->expiry('fee_reminder'));
        $this->assertSame('29 Dec 10:00', $this->expiry('bulk'));
        $this->assertSame('29 Dec 10:00', $this->expiry('result'));
    }

    public function test_the_night_does_not_count(): void
    {
        $this->pair();
        $this->night();
        $this->assertSame('29 Dec 00:00', $this->expiry('absent_alert'), 'an absence alert is about its day');
        // 11 hours today, 13 of tomorrow's 14.
        $this->assertSame('29 Dec 20:00', $this->expiry('bulk'));
        // 11 + 4 x 14 = 67, and 5 more.
        $this->assertSame('2 Jan 12:00', $this->expiry('fee_reminder'));
        // Written at night: the time starts in the morning.
        $this->travelTo(Carbon::parse('2026-12-28 23:00', 'Asia/Karachi')->utc());
        $this->assertSame('30 Dec 17:00', $this->expiry('bulk'));
        $this->travelTo(Carbon::parse('2026-12-29 02:00', 'Asia/Karachi')->utc());
        $this->assertSame('30 Dec 17:00', $this->expiry('bulk'));
    }

    public function test_a_break_in_the_middle_of_the_day_does_not_count(): void
    {
        $this->pair();
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '13:00', 'quiet_to' => '14:00']])->save());
        $this->assertSame('29 Dec 11:00', $this->expiry('bulk'));
    }

    public function test_an_sms_company_has_no_sending_hours(): void
    {
        $this->night();
        $this->inTenant(fn () => $this->provider->forceFill(['driver' => 'http'])->save());
        $this->assertSame('29 Dec 10:00', $this->expiry('bulk'));
    }

    public function test_the_phone_gets_it_until_that_time_and_not_after(): void
    {
        $phone = $this->pair();
        $this->queueSms(2);
        $this->travel(24 * 60 - 1)->minutes();
        $ids = array_column($this->jobs($phone), 'id');
        $this->assertCount(2, $ids);
        $this->report($phone, $ids, 'not_tried');
        $this->travel(4)->minutes();
        $this->assertSame([], $this->jobs($phone));
        SmsExpiry::run();
        $this->assertSame(['expired' => 2], $this->statuses());
    }

    /** The daily limit makes this a send of several days. That is a plan, not a lost SMS. */
    public function test_a_large_send_that_needs_days_is_not_thrown_away(): void
    {
        $phone = $this->pair();
        $this->inTenant(fn () => SmsPhone::query()->update(['daily_limit' => 50]));
        $this->queueSms(140);
        for ($i = 0; $i < 3 * 24 * 2; $i++) {
            $this->sendAll($phone);
            $this->travel(31)->minutes();
        }
        SmsExpiry::run();
        $this->assertSame(['sent' => 140], $this->statuses());
    }

    public function test_the_schools_own_slow_speed_does_not_throw_sms_away(): void
    {
        $phone = $this->pair();
        $this->inTenant(fn () => SmsPhone::query()->update(['rate_count' => 2, 'rate_unit' => 'hour']));
        $this->queueSms(60); // 30 hours
        for ($i = 0; $i < 33; $i++) {
            $this->sendAll($phone);
            $this->travel(61)->minutes();
        }
        SmsExpiry::run();
        $this->assertSame(['sent' => 60], $this->statuses());
    }

    public function test_more_than_three_days_still_ends(): void
    {
        $this->pair();
        $this->inTenant(fn () => SmsPhone::query()->update(['daily_limit' => 10]));
        $this->queueSms(400);
        $last = $this->inTenant(fn () => Message::query()->max('expires_at'));
        $this->assertTrue(now()->addDays(5)->gt($last), $last);
        $this->assertTrue(now()->addDays(3)->lt($last), $last);
    }

    public function test_send_again_starts_the_time_again(): void
    {
        $phone = $this->pair();
        $this->night();
        $batch = $this->queueSms(1);
        $this->report($phone, array_column($this->jobs($phone), 'id'), 'failed', ['error' => 'The SIM could not send it']);
        $this->travelTo(Carbon::parse('2026-12-30 10:00', 'Asia/Karachi')->utc());
        $this->assertSame(1, $this->inTenant(fn () => app(MessagingService::class)->retry($batch)));
        $this->assertSame('31 Dec 20:00', $this->inTenant(fn () => $batch->messages()->first()->expires_at)->setTimezone('Asia/Karachi')->format('j M H:i'));
    }

    public function test_sending_hours_of_a_few_minutes_do_not_hang_the_page(): void
    {
        $this->pair();
        $this->inTenant(fn () => $this->provider->forceFill(['config' => ['quiet_from' => '10:01', 'quiet_to' => '10:00']])->save());
        $this->queueSms(1, source: 'fee_reminder');
        $last = $this->inTenant(fn () => Message::query()->max('expires_at'));
        $this->assertTrue(now()->addDays(14)->gte($last), $last);
    }

    private function tenantPath(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }
}
