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
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Phase 8G: the school's own phone sends SMS (TaleemERP SMS Phone app). */
class SmsPhoneGatewayTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // nothing must be sent to any outside SMS company
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    /** Website: add "School phone", get a code; app: pair with it. Returns the phone's key. */
    private function pairPhone(string $model = 'A12'): string
    {
        $this->actingAs($this->owner)->post($this->url('communication/providers'), ['driver' => 'taleem_phone', 'name' => 'School phone'])->assertSessionHasNoErrors();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());
        $this->post($this->url("communication/providers/{$provider->id}/pair"))->assertSessionHas('pairing');
        $pairing = session('pairing');
        $code = $pairing['code'];
        $this->assertMatchesRegularExpression('/^\d{8}$/', $code);
        // The QR holds a link with the code; no school address is needed.
        $this->assertStringEndsWith("/sms-pair?c={$code}", $pairing['link']);
        $this->assertStringStartsWith('<svg', $pairing['qr']);

        return $this->postJson('/api/v1/gateway/pair', [
            'code' => $code,
            'device' => ['brand' => 'Samsung', 'model' => $model, 'android' => '11', 'app_version' => '1.0'],
            'sims' => [['slot' => 0, 'carrier' => 'Jazz'], ['slot' => 1, 'carrier' => 'Zong']],
        ])->assertCreated()->assertJsonPath('school.name', 'Al-Noor School')->assertJsonPath('phone.name', 'Samsung A12')->json('token');
    }

    private function phone(string $token): static
    {
        return $this->flushHeaders()->withToken($token);
    }

    public function test_phone_pairs_collects_sends_and_reports(): void
    {
        $token = $this->pairPhone();
        $this->assertSame(1, $this->inTenant(fn () => SmsPhone::query()->count()));
        // A code works once.
        $this->postJson('/api/v1/gateway/pair', ['code' => '12345678'])->assertUnprocessable();
        // A normal camera scan opens a help page (it does not use the code).
        $this->get('/sms-pair?c=12345678')->assertOk()->assertSee('1234 5678')->assertHeader('X-Robots-Tag', 'noindex');

        // The phone says SMS permission is off: the website shows it.
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['sms_allowed' => false, 'app_version' => '1.1'])->assertOk();
        $this->flushHeaders()->actingAs($this->owner)->get($this->url('communication/sms-settings'))
            ->assertInertia(fn ($p) => $p->where('providers.0.phones.0.sms_allowed', false));
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 50])->assertOk();
        $this->assertFalse($this->inTenant(fn () => SmsPhone::query()->first()->device['sms_allowed']));

        // The school sends a batch; nothing goes to an outside company, it waits for the phone.
        $this->inTenant(fn () => app(MessagingService::class)->queue('Holiday', 'sms', [['to' => '0300 1110001', 'body' => 'School closed tomorrow.'], ['to' => '0321 2220002', 'body' => 'School closed tomorrow.']], $this->owner));
        Http::assertNothingSent();
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 76, 'charging' => true, 'network' => 'wifi'])->assertOk()->assertJsonPath('waiting', 2)->assertJsonPath('poll_seconds', 5);

        $jobs = $this->phone($token)->postJson('/api/v1/gateway/jobs', ['limit' => 10])->assertOk()->assertJsonCount(2, 'jobs')->json('jobs');
        $this->assertSame('+923001110001', $jobs[0]['to']);
        // Asking again gives nothing: they are already with this phone.
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertJsonCount(0, 'jobs');

        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [
            ['id' => $jobs[0]['id'], 'status' => 'sent'], ['id' => $jobs[1]['id'], 'status' => 'failed', 'error' => 'No service'],
        ]])->assertOk()->assertJsonPath('sent_today', 1);
        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $jobs[0]['id'], 'status' => 'delivered']]])->assertOk()->assertJsonPath('sent_today', 1);
        $statuses = $this->inTenant(fn () => Message::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(['delivered', 'failed'], $statuses);

        // The settings page shows the phone with its SIMs and battery.
        $this->actingAs($this->owner)->get($this->url('communication/sms-settings'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('providers.0.phones.0.battery', 76)->where('providers.0.phones.0.sims.0.carrier', 'Jazz')->where('providers.0.phones.0.online', true));
    }

    public function test_limits_pause_and_unconfirmed_messages(): void
    {
        $token = $this->pairPhone();
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $this->inTenant(fn () => app(MessagingService::class)->queue('Fee', 'sms', array_map(fn ($i) => ['to' => '0300 11100'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'body' => 'Fee reminder'], range(1, 5)), $this->owner));

        // Paused from the website: the phone gets nothing.
        $this->actingAs($this->owner)->put($this->url("communication/sms-phones/{$phone->id}"), ['paused' => true])->assertSessionHasNoErrors();
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertJsonCount(0, 'jobs')->assertJsonPath('paused', true);
        // Daily limit 10 with 9 already sent today: only 1 more.
        $this->put($this->url("communication/sms-phones/{$phone->id}"), ['paused' => false, 'daily_limit' => 10])->assertSessionHasNoErrors();
        $this->inTenant(fn () => SmsPhone::query()->whereKey($phone->id)->update(['sent_day' => now()->toDateString(), 'sent_today' => 9]));
        $jobs = $this->phone($token)->postJson('/api/v1/gateway/jobs', ['limit' => 10])->assertJsonCount(1, 'jobs')->json('jobs');

        // The phone switched off before confirming: after 10 minutes the SMS goes back to the queue.
        $this->travel(11)->minutes();
        $this->artisan('schedule:test', ['--name' => 'sms-phone-requeue'])->assertSuccessful();
        $this->assertSame('queued', $this->inTenant(fn () => Message::query()->find($jobs[0]['id'])->status));

        // Removed from the website: its key stops working.
        $this->actingAs($this->owner)->delete($this->url("communication/sms-phones/{$phone->id}"))->assertSessionHasNoErrors();
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat')->assertUnauthorized();
    }

    public function test_keys_cannot_cross_schools(): void
    {
        $token = $this->pairPhone();
        [$other, $otherOwner] = $this->makeInstitution('Other School', 'other-school');
        // The other school has its own phone gateway and a waiting SMS.
        app(TenantContext::class)->runAs($other, function () use ($otherOwner) {
            MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'Their phone', 'is_active' => true, 'config' => []]);
            app(MessagingService::class)->queue('x', 'sms', [['to' => '0300 9999999', 'body' => 'Other school message']], $otherOwner);
        });
        // Our phone never sees it.
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertOk()->assertJsonCount(0, 'jobs')->assertJsonPath('waiting', 0);
        $this->phone('gw_'.str_repeat('x', 48))->postJson('/api/v1/gateway/jobs')->assertUnauthorized();
        $this->phone('not-a-gateway-key')->postJson('/api/v1/gateway/jobs')->assertUnauthorized();
    }

    public function test_a_code_from_one_school_never_connects_to_another_and_old_style_school_check_still_works(): void
    {
        $this->actingAs($this->owner)->post($this->url('communication/providers'), ['driver' => 'taleem_phone', 'name' => 'School phone'])->assertSessionHasNoErrors();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());
        $this->post($this->url("communication/providers/{$provider->id}/pair"));
        $code = session('pairing')['code'];
        // Typed with the wrong school address: refused (and the code is used up).
        $this->postJson('/api/v1/gateway/pair', ['school' => 'other-school', 'code' => $code])->assertUnprocessable();
        $this->post($this->url("communication/providers/{$provider->id}/pair"));
        $code = session('pairing')['code'];
        $this->postJson('/api/v1/gateway/pair', ['school' => 'AL-NOOR', 'code' => $code])->assertCreated()->assertJsonPath('school.slug', 'al-noor');
    }

    public function test_check_and_test_sms_work_when_the_phone_is_asleep(): void
    {
        $this->pairPhone();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());
        $this->withoutExceptionHandling();
        // Phone awake.
        $this->actingAs($this->owner)->from($this->url('communication/sms-settings'))->post($this->url("communication/providers/{$provider->id}/test"))->assertRedirect();
        $this->post($this->url("communication/providers/{$provider->id}/test"), ['phone' => '03114078225'])->assertRedirect();
        $this->get($this->url('communication/sms-settings'))->assertOk();
        // Screen off: not seen for 10 minutes.
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subMinutes(10)]));
        $this->post($this->url("communication/providers/{$provider->id}/test"))->assertRedirect();
        $this->post($this->url("communication/providers/{$provider->id}/test"), ['phone' => '03114078225'])->assertRedirect();
        $this->get($this->url('communication/sms-settings'))->assertOk();
        $this->assertStringStartsWith('Test failed: Queued, but no phone is connected', $provider->fresh()->last_test_result);
        // The test message waits for the phone to wake up and collect it.
        $this->assertSame(2, $this->inTenant(fn () => Message::query()->where('provider_id', $provider->id)->where('status', 'queued')->count()));
    }

    public function test_every_message_driver_class_loads(): void
    {
        foreach (glob(app_path('Modules/Communication/Drivers/*Driver.php')) as $file) {
            $class = 'App\\Modules\\Communication\\Drivers\\'.basename($file, '.php');
            $this->assertTrue((new \ReflectionClass($class))->isInstantiable() || interface_exists($class), $class);
        }
    }

    public function test_a_sleeping_phone_is_woken_by_a_silent_push_when_sms_is_queued(): void
    {
        $token = $this->pairPhone();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());

        // Without Firebase on the server, the app is told it must stay awake.
        $this->withToken($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 80])->assertOk()->assertJsonPath('can_wake', false);

        // Firebase set up on the server (fake key and fake Google).
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 60);
        $removed = false;
        Http::swap(new Factory);
        Http::fake([
            'fcm.googleapis.com/*' => function () use (&$removed) {
                return $removed
                    ? Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'projects/taleem-test/messages/1']);
            },
            '*' => Http::response('', 500), // nothing else may be called
        ]);

        // The app switches to battery saver and sends its push address.
        $this->withToken($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 80, 'push_token' => 'phone-push-token-123', 'wake_mode' => 'push'])
            ->assertOk()->assertJsonPath('can_wake', true);
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $this->assertSame('push', $phone->wake_mode);
        $this->assertArrayNotHasKey('push_token', $phone->toArray()); // never sent to the browser

        // Ten minutes later it is asleep: reachable, not "online".
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subMinutes(10)]));
        $phone = $phone->fresh();
        $this->assertFalse($phone->online());
        $this->assertTrue($phone->sleeping());
        $this->flushHeaders()->actingAs($this->owner)->get($this->url('communication/sms-settings'))->assertOk()->assertInertia(fn ($p) => $p->where('providers.0.phones.0.sleeping', true));

        // "Check connection" says it is asleep and wakes it.
        $this->post($this->url("communication/providers/{$provider->id}/test"))->assertRedirect();
        $this->assertStringStartsWith('Asleep to save battery: Samsung A12.', $provider->fresh()->last_test_result);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com')
            && $r['message']['token'] === 'phone-push-token-123' && $r['message']['data']['type'] === 'sms_wake'
            && $r['message']['android']['priority'] === 'HIGH' && ! isset($r['message']['notification']));

        // A test SMS while asleep is accepted (not "no phone connected").
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => null]));
        $this->post($this->url("communication/providers/{$provider->id}/test"), ['phone' => '03114078225'])->assertRedirect();
        $this->assertStringContainsString('accepted', $provider->fresh()->last_test_result);
        Http::assertSentCount(2);

        // The minute sweep re-wakes a phone that still has SMS waiting (at most every 2 minutes).
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => now()->subMinute()]));
        $this->assertSame(0, app(SmsPhoneWaker::class)->sweep(), 'not again within 2 minutes');
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => now()->subMinutes(3)]));
        $this->assertSame(1, app(SmsPhoneWaker::class)->sweep());
        $this->assertSame(0, app(SmsPhoneWaker::class)->sweep());

        // Google says the app was removed: the push address is forgotten.
        $removed = true;
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => null]));
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($provider->id, now: true));
        $this->assertNull($this->inTenant(fn () => SmsPhone::query()->value('push_token')));
        @unlink($credentials);
    }

    public function test_wake_up_test_shows_whether_the_phone_answers(): void
    {
        $token = $this->pairPhone();
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $base = $this->url("communication/sms-phones/{$phone->id}");

        // Firebase not set up on the server: says so plainly.
        $this->postJson("{$base}/wake-test")->assertStatus(422)->assertJsonPath('errors.phone.0', fn ($m) => str_contains($m, 'not set up on this website'));
        $this->get($this->url('communication/sms-settings'))->assertInertia(fn ($p) => $p->where('providers.0.can_wake', false)->where('providers.0.phones.0.wake_ready', false));

        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 60);
        Http::swap(new Factory);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/taleem-test/messages/1']), '*' => Http::response('', 500)]);

        // The phone has not sent its wake-up address yet.
        $this->postJson("{$base}/wake-test")->assertStatus(422)->assertJsonPath('errors.phone.0', fn ($m) => str_contains($m, 'not signed up for wake-ups'));
        $this->withToken($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 80, 'push_token' => 'phone-push-token-9', 'wake_mode' => 'push'])->assertOk();
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subMinutes(10)]));

        $sentAt = $this->postJson("{$base}/wake-test")->assertOk()->json('sent_at');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com') && $r['message']['data']['type'] === 'sms_wake');
        // Before the phone answers, last seen is older than the wake-up; after its check-in it is newer.
        $this->assertLessThan(strtotime($sentAt), strtotime($this->getJson("{$base}/seen")->json('last_seen_at')));
        $this->travel(4)->seconds();
        $this->withToken($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 80])->assertOk();
        $this->assertGreaterThanOrEqual(strtotime($sentAt), strtotime($this->getJson("{$base}/seen")->json('last_seen_at')));
        @unlink($credentials);
    }

    public function test_phone_reports_blocked_background_internet_and_last_wake_up_to_the_website(): void
    {
        $token = $this->pairPhone();
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['bg_data' => false, 'last_wake' => '19 Dec, 9:20 AM · Could not reach the school: No internet.', 'app_version' => '1.0.120'])->assertOk();
        $device = $this->inTenant(fn () => SmsPhone::query()->first()->device);
        $this->assertFalse($device['bg_data']);
        $this->assertSame('1.0.120', $device['app_version']);
        $this->assertStringContainsString('Could not reach', $device['last_wake']);

        // A later heartbeat without these fields keeps them; a fixed phone reports true.
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 60])->assertOk();
        $this->assertFalse($this->inTenant(fn () => SmsPhone::query()->first()->device['bg_data']));
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['bg_data' => true])->assertOk();
        $this->assertTrue($this->inTenant(fn () => SmsPhone::query()->first()->device['bg_data']));

        $this->flushHeaders()->actingAs($this->owner)->get($this->url('communication/sms-settings'))->assertOk()->assertInertia(fn ($p) => $p->where('providers.0.phones.0.bg_data', true)->where('providers.0.phones.0.last_wake', '19 Dec, 9:20 AM · Could not reach the school: No internet.'));
    }
}
