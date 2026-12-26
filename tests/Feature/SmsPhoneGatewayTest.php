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
use Illuminate\Support\Facades\DB;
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

        // The phone switched off before confirming: not after 10 minutes (its report may still come)...
        $this->travel(11)->minutes();
        $this->artisan('schedule:test', ['--name' => 'sms-phone-requeue'])->assertSuccessful();
        $this->assertSame('sending', $this->inTenant(fn () => Message::query()->find($jobs[0]['id'])->status));
        // ...but after 30 minutes the SMS goes back to the queue.
        $this->travel(20)->minutes();
        $this->artisan('schedule:test', ['--name' => 'sms-phone-requeue'])->assertSuccessful();
        $this->assertSame('queued', $this->inTenant(fn () => Message::query()->find($jobs[0]['id'])->status));

        // Its late report arrives: counted as sent, so it is not handed out (and texted) again.
        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $jobs[0]['id'], 'status' => 'sent']]])->assertOk();
        $late = $this->inTenant(fn () => Message::query()->find($jobs[0]['id']));
        $this->assertSame('sent', $late->status);
        $this->assertSame($phone->id, $late->sms_phone_id);
        $this->put($this->url("communication/sms-phones/{$phone->id}"), ['daily_limit' => 50])->assertSessionHasNoErrors();
        $this->assertNotContains($jobs[0]['id'], array_column($this->phone($token)->postJson('/api/v1/gateway/jobs', ['limit' => 20])->json('jobs'), 'id'));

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

        // A "late report" naming the other school's SMS changes nothing there.
        $theirs = app(TenantContext::class)->runAs($other, fn () => Message::query()->where('body', 'Other school message')->firstOrFail());
        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $theirs->id, 'status' => 'sent']]])->assertOk();
        $this->assertSame('queued', app(TenantContext::class)->runAs($other, fn () => $theirs->fresh()->status));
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

        // The minute sweep re-wakes a phone that still has SMS waiting (at most once a minute, then slower).
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => now()->subSeconds(50)]));
        $this->assertSame(0, app(SmsPhoneWaker::class)->sweep(), 'not again within a minute');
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

    public function test_sending_hours_keep_sms_waiting_at_night_and_send_them_in_the_morning(): void
    {
        $token = $this->pairPhone();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());

        // Both times or neither; not the same time.
        $this->actingAs($this->owner)->put($this->url("communication/providers/{$provider->id}"), ['name' => 'School phone', 'quiet_from' => '21:00'])->assertSessionHasErrors('quiet_to');
        $this->put($this->url("communication/providers/{$provider->id}"), ['name' => 'School phone', 'quiet_from' => '21:00', 'quiet_to' => '21:00'])->assertSessionHasErrors('quiet_from');
        $this->put($this->url("communication/providers/{$provider->id}"), ['name' => 'School phone', 'quiet_from' => '21:00', 'quiet_to' => '07:00'])->assertSessionHasNoErrors();
        $provider = $provider->fresh();

        // Pakistan time: 22:30 and 02:00 are quiet (until 07:00); 07:00 and 15:00 are not.
        $pk = fn (string $t) => Carbon::parse("2026-12-19 {$t}", 'Asia/Karachi');
        $this->assertSame('2026-12-20 07:00', $provider->quietUntil($pk('22:30'))->setTimezone('Asia/Karachi')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-19 07:00', $provider->quietUntil($pk('02:00'))->setTimezone('Asia/Karachi')->format('Y-m-d H:i'));
        $this->assertNull($provider->quietUntil($pk('07:00')));
        $this->assertNull($provider->quietUntil($pk('15:00')));
        // A same-day window, e.g. a lunch break.
        $provider->config = ['quiet_from' => '13:00', 'quiet_to' => '14:00'];
        $this->assertNotNull($provider->quietUntil($pk('13:30')));
        $this->assertNull($provider->quietUntil($pk('12:59')));

        // At night: an SMS waits; the phone is handed nothing and told when sending starts.
        $this->travelTo($pk('23:00'));
        $this->inTenant(fn () => app(MessagingService::class)->queue('Late', 'sms', [['to' => '0300 1110001', 'body' => 'Reminder']], $this->owner));
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertOk()->assertJsonCount(0, 'jobs')
            ->assertJsonPath('quiet_until', $pk('07:00')->addDay()->utc()->toIso8601String())->assertJsonPath('quiet_until_label', '7:00 AM');
        $this->assertSame(0, $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($provider->id, now: true)), 'no wake-up at night');

        // Morning: it goes out.
        $this->travelTo($pk('07:01')->addDay());
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertOk()->assertJsonCount(1, 'jobs')->assertJsonPath('quiet_until', null);
    }

    public function test_waiting_sms_travel_inside_the_wake_up_encrypted_so_a_phone_without_internet_can_send(): void
    {
        $token = $this->pairPhone();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 60);
        $googleUp = true;
        $pushes = [];
        Http::swap(new Factory);
        Http::fake([
            'fcm.googleapis.com/*' => function ($request) use (&$googleUp, &$pushes) {
                $pushes[] = $request['message'];

                return $googleUp ? Http::response(['name' => 'projects/taleem-test/messages/1']) : Http::response('', 503);
            },
            '*' => Http::response('', 500),
        ]);

        // The phone sends its push address and its own key (once, over HTTPS).
        $key = base64_encode(random_bytes(32));
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['push_token' => 'tok-1', 'wake_mode' => 'push', 'push_key' => 'too-short'])->assertUnprocessable();
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['push_token' => 'tok-1', 'wake_mode' => 'push', 'push_key' => $key])->assertOk();
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $this->assertSame($key, $phone->push_key);
        $this->assertStringNotContainsString($key, (string) DB::table('sms_phones')->value('push_key'), 'stored encrypted');
        $this->assertArrayNotHasKey('push_key', $phone->toArray());

        // Two SMS are made: pressing Send wakes the phone at once, the wake-up carries them,
        // encrypted, and they are claimed for this phone.
        $this->withoutDefer();
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subMinutes(10)]));
        $this->inTenant(fn () => app(MessagingService::class)->queue('Fees', 'sms', [['to' => '0300 1110001', 'body' => 'فیس یاد دہانی'], ['to' => '0321 2220002', 'body' => 'Fee reminder']], $this->owner));
        $this->assertCount(1, $pushes);
        $this->assertSame(0, $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($provider->id, now: true)), 'not woken twice within seconds');
        $this->assertCount(1, $pushes);
        $data = $pushes[0]['data'];
        $this->assertSame('sms_jobs', $data['type']);
        $this->assertSame('1200s', $pushes[0]['android']['ttl']);
        $this->assertStringNotContainsString('0300', json_encode($data), 'Google sees no numbers');
        $this->assertStringNotContainsString('Fee reminder', json_encode($data), 'or text');
        $plain = app(SmsPushJobs::class)->decrypt($key, $data['n'], $data['c']);
        $this->assertSame(['فیس یاد دہانی', 'Fee reminder'], array_column($plain['jobs'], 'body'));
        $this->assertGreaterThan(now()->getTimestamp(), $plain['exp']);
        $this->assertNull(app(SmsPushJobs::class)->decrypt(base64_encode(random_bytes(32)), $data['n'], $data['c']), 'another key cannot read it');
        $ids = array_column($plain['jobs'], 'id');
        $this->assertSame(['sending', 'sending'], $this->inTenant(fn () => Message::query()->whereIn('id', $ids)->orderBy('id')->pluck('status')->all()));

        // Not handed to the normal collection at the same time...
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertJsonCount(0, 'jobs');
        // ...but if the wake-up was lost, collected normally after 2 minutes.
        $this->travel(3)->minutes();
        $this->phone($token)->postJson('/api/v1/gateway/jobs')->assertJsonCount(2, 'jobs');
        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $ids[0], 'status' => 'sent'], ['id' => $ids[1], 'status' => 'sent']]])->assertOk();

        // It was in contact and did not send what was inside: plain wake-ups for a day (SmsPhonePushedRetryTest). Not here.
        $this->assertNotNull($this->inTenant(fn () => SmsPhone::query()->value('plain_until')));
        $this->inTenant(fn () => SmsPhone::query()->update(['plain_until' => null]));

        // Google down: the SMS are given back, not stuck, and a plain wake-up is tried.
        Cache::put('fcm:access-token', 'test-access', 600); // the fake sign-in expired during travel()
        $googleUp = false;
        $pushes = [];
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => null]));
        $this->inTenant(fn () => app(MessagingService::class)->queue('Notice', 'sms', [['to' => '0300 3330003', 'body' => 'Holiday']], $this->owner));
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($provider->id, now: true));
        $this->assertSame('sms_jobs', $pushes[0]['data']['type']);
        $this->assertSame('sms_wake', $pushes[1]['data']['type']);
        $this->assertSame('queued', $this->inTenant(fn () => Message::query()->where('body', 'Holiday')->value('status')));

        // A phone with SMS switched off gets only a plain wake-up (nothing claimed for it).
        $googleUp = true;
        $pushes = [];
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['sms_allowed' => false])->assertOk();
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => null]));
        $this->inTenant(fn () => app(SmsPhoneWaker::class)->wake($provider->id, now: true));
        $this->assertSame('sms_wake', $pushes[0]['data']['type']);
        @unlink($credentials);
    }

    public function test_a_test_sms_reports_success_when_it_travels_inside_the_wake_up_even_after_days_unseen(): void
    {
        $token = $this->pairPhone();
        $provider = $this->inTenant(fn () => MessageProvider::query()->where('driver', 'taleem_phone')->firstOrFail());
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 60);
        $pushes = [];
        Http::swap(new Factory);
        Http::fake([
            'fcm.googleapis.com/*' => function ($request) use (&$pushes) {
                $pushes[] = $request['message'];

                return Http::response(['name' => 'projects/taleem-test/messages/1']);
            },
            '*' => Http::response('', 500),
        ]);
        // "Always on" chosen in the app, but Android stopped it three days ago.
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['push_token' => 'tok-1', 'wake_mode' => 'always', 'push_key' => base64_encode(random_bytes(32))])->assertOk();
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subDays(3)]));
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $this->assertFalse($phone->online());
        $this->assertTrue($phone->sleeping(), 'can still be woken: shown as asleep, not "Not seen"');

        $this->actingAs($this->owner)->from($this->url('communication/sms-settings'))
            ->post($this->url("communication/providers/{$provider->id}/test"), ['phone' => '03114078225'])->assertRedirect();
        $this->assertStringStartsWith('Test SMS sent to', $provider->fresh()->last_test_result);
        $this->assertSame('sms_jobs', $pushes[0]['data']['type'], 'the SMS went inside the wake-up');
        $m = $this->inTenant(fn () => Message::query()->where('provider_id', $provider->id)->latest('id')->firstOrFail());
        $this->assertSame(['sending', $phone->id], [$m->status, $m->sms_phone_id]);

        // A second test straight after a wake-up (within 20 s) still goes at once.
        $this->inTenant(fn () => SmsPhone::query()->update(['woken_at' => now()]));
        $pushes = [];
        $this->post($this->url("communication/providers/{$provider->id}/test"), ['phone' => '03114078225'])->assertRedirect();
        $this->assertCount(1, $pushes);
        $this->assertStringStartsWith('Test SMS sent to', $provider->fresh()->last_test_result);

        // The phone's report counts as contact: it is seen again.
        $this->phone($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $m->id, 'status' => 'sent']]])->assertOk();
        $this->assertTrue($this->inTenant(fn () => SmsPhone::query()->firstOrFail())->online());
        $this->assertSame('sent', $m->fresh()->status);

        // Not seen for over a week: maybe off or the app removed, so not counted as reachable.
        $this->inTenant(fn () => SmsPhone::query()->update(['last_seen_at' => now()->subDays(8)]));
        $this->assertFalse($this->inTenant(fn () => SmsPhone::query()->firstOrFail())->reachable());
        @unlink($credentials);
    }

    public function test_a_message_from_the_site_wakes_the_phone_at_once_and_stuck_ones_are_rescued(): void
    {
        $token = $this->pairPhone();
        $credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($credentials, '{}');
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $credentials]);
        Cache::put('fcm:access-token', 'test-access', 600);
        $pushes = [];
        Http::swap(new Factory);
        Http::fake([
            'fcm.googleapis.com/*' => function ($request) use (&$pushes) {
                $pushes[] = $request['message'];

                return Http::response(['name' => 'projects/taleem-test/messages/1']);
            },
            '*' => Http::response('', 500),
        ]);
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['push_token' => 'tok-1', 'wake_mode' => 'push', 'push_key' => base64_encode(random_bytes(32))])->assertOk();
        $this->withoutDefer();
        $send = fn (string $body) => $this->inTenant(fn () => app(MessagingService::class)->queue('Notice', 'sms', [['to' => '0300 1110001', 'body' => $body]], $this->owner));

        // Pressing Send: the wake-up goes at once and carries the SMS (no waiting for the minute check).
        $send('Absent today');
        $this->assertCount(1, $pushes);
        $this->assertSame('sms_jobs', $pushes[0]['data']['type']);
        $this->assertSame('sending', $this->inTenant(fn () => Message::query()->where('body', 'Absent today')->value('status')));

        // Another message 10 seconds later gets its own wake-up.
        $this->travel(10)->seconds();
        $pushes = [];
        $send('Fee reminder');
        $this->assertCount(1, $pushes);
        $this->assertSame('sending', $this->inTenant(fn () => Message::query()->where('body', 'Fee reminder')->value('status')));

        // Within 5 seconds of a wake-up a new one is not sent; the SMS waits a moment...
        $pushes = [];
        $send('Holiday tomorrow');
        $this->assertCount(0, $pushes);
        $waker = app(SmsPhoneWaker::class);
        // ...the phone reported just now (seen), so a fresh SMS is left for it to collect...
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', [])->assertOk();
        $this->travel(20)->seconds();
        $this->assertSame(0, $waker->sweep());
        // ...but once it has waited 40 seconds it is stuck, and the minute check wakes the phone even though it was seen.
        $this->travel(45)->seconds();
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', [])->assertOk();
        Cache::put('fcm:access-token', 'test-access', 600);
        $this->assertSame(1, $waker->sweep());
        $this->assertSame('sending', $this->inTenant(fn () => Message::query()->where('body', 'Holiday tomorrow')->value('status')));
        // A wake-up is not repeated within a minute.
        $this->inTenant(fn () => Message::query()->where('body', 'Holiday tomorrow')->update(['status' => 'queued', 'sms_phone_id' => null, 'created_at' => now()->subMinutes(5)]));
        $this->assertSame(0, $waker->sweep());
        @unlink($credentials);
    }

    public function test_long_batches_only_put_what_fits_into_one_wake_up(): void
    {
        $token = $this->pairPhone();
        $key = base64_encode(random_bytes(32));
        $this->phone($token)->postJson('/api/v1/gateway/heartbeat', ['push_token' => 'tok-1', 'push_key' => $key])->assertOk();
        $this->inTenant(fn () => app(MessagingService::class)->queue('Long', 'sms', array_map(fn ($i) => ['to' => '0300 111'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'body' => str_repeat('طویل پیغام ', 40)], range(1, 8)), $this->owner));
        $phone = $this->inTenant(fn () => SmsPhone::query()->firstOrFail());
        $handed = $this->inTenant(fn () => app(SmsPushJobs::class)->handOut($phone));
        $this->assertNotNull($handed);
        $this->assertLessThanOrEqual(SmsPushJobs::MAX_CIPHERTEXT, strlen($handed['data']['c']));
        $this->assertLessThan(8, count($handed['ids']));
        $this->assertSame(8 - count($handed['ids']), $this->inTenant(fn () => Message::query()->where('status', 'queued')->count()), 'the rest wait for normal collection');
    }
}
