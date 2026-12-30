<?php

namespace Tests\Feature;

use App\Core\Push\PushService;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\UserNotification;
use App\Models\Institution;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Mobile Phase 4: instant phone notifications (FCM) and the app's notification list. */
class PushNotificationTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    /** @var array<string, int> */
    private array $students = [];

    private string $credentials;

    private const TOKEN_A = 'fcm-token-aaaaaaaaaaaaaaaaaaaaaaaa:APA91bHk';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = app(TenantContext::class)->runAs($this->school, fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = app(TenantContext::class)->runAs($this->school, fn () => AcademicSession::query()->firstOrFail());
        $this->post($this->url('students'), ['name' => 'Ahmed', 'gender' => 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $this->a->id, 'father' => ['name' => 'Father Ahmed', 'phone' => '0300 1110001'], 'mother' => ['name' => 'Mother Ahmed']])->assertSessionHasNoErrors();
        $this->students = app(TenantContext::class)->runAs($this->school, fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());

        // A throwaway service account with a real RSA key, so signing works.
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentials, json_encode(['client_email' => 'push@taleem-test.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['services.fcm.project_id' => 'taleem-test', 'services.fcm.credentials' => $this->credentials]);
        Cache::forget('fcm:access-token');
    }

    protected function tearDown(): void
    {
        @unlink($this->credentials);
        parent::tearDown();
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function parent(): User
    {
        $g = app(TenantContext::class)->runAs($this->school, fn () => Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students['Ahmed'])->primaryGuardian());
        $this->actingAs($this->owner)->post($this->url("students/{$this->students['Ahmed']}/guardians/{$g->id}/login"))->assertSessionHasNoErrors();
        $user = User::query()->findOrFail(app(TenantContext::class)->runAs($this->school, fn () => Guardian::query()->findOrFail($g->id)->user_id));
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function app_(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function fakeGoogle(int $fcmStatus = 200, array $fcmBody = ['name' => 'projects/taleem-test/messages/1']): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
            'fcm.googleapis.com/*' => Http::response($fcmBody, $fcmStatus),
        ]);
    }

    private function diary(): void
    {
        $this->actingAs($this->owner)->post($this->url('diary'), ['class_id' => $this->a->class_id, 'section_id' => $this->a->id, 'entry_date' => '2026-12-10', 'body' => 'Revise page 34.', 'status' => 'published'])->assertSessionHasNoErrors();
    }

    public function test_diary_reaches_the_parents_phone_instantly(): void
    {
        $this->fakeGoogle();
        $token = $this->parent()->createToken('phone')->plainTextToken;
        $this->app_($token)->putJson('/api/v1/devices/current/push-token', ['token' => self::TOKEN_A])->assertOk()->assertJsonPath('push.registered', true);
        $this->app_($token)->getJson('/api/v1/me')->assertJsonPath('push.available', true)->assertJsonPath('push.registered', true);

        $this->diary();

        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'fcm.googleapis.com/v1/projects/taleem-test/messages:send')) {
                return false;
            }
            $m = $r['message'];

            return $r->hasHeader('Authorization', 'Bearer ya29.test') && $m['token'] === self::TOKEN_A && $m['android']['priority'] === 'HIGH'
                && $m['android']['notification']['channel_id'] === 'diary' && $m['data']['school'] === 'al-noor' && $m['data']['type'] === 'diary'
                && str_starts_with($m['notification']['title'], 'Diary:');
        });
        $this->assertSame(1, DB::table('push_outbox')->whereNotNull('sent_at')->count());
    }

    public function test_failed_sends_are_retried_and_gone_phones_forgotten(): void
    {
        $this->fakeGoogle(503, ['error' => ['code' => 503]]);
        $token = $this->parent()->createToken('phone')->plainTextToken;
        $this->app_($token)->putJson('/api/v1/devices/current/push-token', ['token' => self::TOKEN_A])->assertOk();
        $this->diary();
        $row = DB::table('push_outbox')->first();
        $this->assertNull($row->sent_at);
        $this->assertSame(1, (int) $row->attempts);

        // Cron a minute later: Google now says the app was removed from that phone.
        Http::swap(new Factory);
        $this->fakeGoogle(404, ['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]]);
        app(PushService::class)->flush();
        $this->assertNotNull(DB::table('push_outbox')->first()->sent_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->whereNotNull('push_token')->count());
    }

    public function test_nothing_is_queued_when_not_configured_or_no_phone(): void
    {
        Http::fake();
        $token = $this->parent()->createToken('phone')->plainTextToken;
        // No phone registered yet: bell only.
        $this->diary();
        $this->assertSame(0, DB::table('push_outbox')->count());

        config(['services.fcm.credentials' => '/nowhere/fcm.json']);
        $this->app_($token)->putJson('/api/v1/devices/current/push-token', ['token' => self::TOKEN_A])->assertOk()->assertJsonPath('push.available', false);
        $this->diary();
        $this->assertSame(0, DB::table('push_outbox')->count());
        Http::assertNothingSent();
        $this->assertSame(2, UserNotification::query()->count()); // the bell still has both
    }

    public function test_one_phone_belongs_to_whoever_signed_in_last_and_sign_out_stops_pushes(): void
    {
        $parent = $this->parent();
        $teacher = $this->makeStaff($this->school, 'teacher');
        $t1 = $teacher->createToken('shared phone')->plainTextToken;
        $this->app_($t1)->putJson('/api/v1/devices/current/push-token', ['token' => self::TOKEN_A])->assertOk();
        $t2 = $parent->createToken('shared phone')->plainTextToken;
        $this->app_($t2)->putJson('/api/v1/devices/current/push-token', ['token' => self::TOKEN_A])->assertOk();
        $this->assertSame([$parent->id], app(PushService::class)->reachable([$teacher->id, $parent->id]));

        $this->app_($t2)->getJson('/api/v1/devices')->assertJsonPath('data.0.push', true);
        $this->app_($t2)->deleteJson('/api/v1/devices/current/push-token')->assertJsonPath('push.registered', false);
        $this->assertSame([], app(PushService::class)->reachable([$parent->id]));
        $this->app_($t2)->putJson('/api/v1/devices/current/push-token', ['token' => 'bad token!'])->assertUnprocessable();
    }

    public function test_app_notification_list_and_read(): void
    {
        Http::fake();
        $parent = $this->parent();
        $this->diary();
        $this->diary();
        $token = $parent->createToken('phone')->plainTextToken;
        $this->app_($token)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('unread', 2)->assertJsonPath('data.0.type', 'diary');
        $id = $this->app_($token)->getJson('/api/v1/notifications')->json('data.0.id');
        $this->app_($token)->postJson('/api/v1/notifications/read', ['ids' => [$id]])->assertJsonPath('unread', 1);
        $this->app_($token)->postJson('/api/v1/notifications/read')->assertJsonPath('unread', 0);
        // Only one's own.
        $other = $this->owner->createToken('phone')->plainTextToken;
        $this->app_($other)->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
    }
}
