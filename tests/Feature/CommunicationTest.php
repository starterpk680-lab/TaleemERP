<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\MessageTemplate;
use App\Models\Communication\Notice;
use App\Models\Communication\UserNotification;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\MessagingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private Section $a;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi')); // Thursday
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->a = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        // Ahmed and Sara are siblings (same father mobile); Bilal has his own family.
        foreach ([['Ahmed', '0300 1110001'], ['Sara', '0300 1110001'], ['Bilal', '0321 2220002']] as [$name, $phone]) {
            $this->post($this->url('students'), [
                'name' => $name, 'gender' => $name === 'Sara' ? 'female' : 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $this->a->id,
                'father' => ['name' => "Father of {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother of {$name}"],
            ])->assertSessionHasNoErrors();
        }
        $this->students = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->pluck('id', 'name')->all());
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function httpGateway(array $extra = []): MessageProvider
    {
        $this->post($this->url('communication/providers'), $extra + [
            'driver' => 'http', 'name' => 'PK SMS', 'cost_per_sms' => 1.5, 'url' => 'https://sms.example.pk/api/send', 'method' => 'GET', 'body_format' => 'form',
            'params' => "api_key=SECRET-KEY-123\nmask={sender}\nto={to}\nmsg={message}", 'sender' => 'ALNOOR', 'phone_format' => 'intl', 'success_contains' => 'OK', 'id_path' => 'id',
        ])->assertSessionHasNoErrors();

        return $this->inTenant(fn () => MessageProvider::query()->latest('id')->firstOrFail());
    }

    private function parentUser(string $studentName): User
    {
        $user = $this->makeStaff($this->school, 'parent', ['user_type' => User::TYPE_PARENT]);
        $this->inTenant(function () use ($user, $studentName) {
            $g = Student::query()->withoutGlobalScope('branch')->with('guardians')->findOrFail($this->students[$studentName])->primaryGuardian();
            Guardian::query()->whereKey($g->id)->update(['user_id' => $user->id]);
        });

        return $user;
    }

    public function test_segments_follow_gsm_and_unicode_rules(): void
    {
        $this->assertSame(1, MessagingService::segments(str_repeat('a', 160)));
        $this->assertSame(2, MessagingService::segments(str_repeat('a', 161)));
        $this->assertSame(1, MessagingService::segments(str_repeat('ب', 70)));
        $this->assertSame(2, MessagingService::segments(str_repeat('ب', 71)));
        $this->assertSame(2, MessagingService::segments(str_repeat('{', 81))); // extension chars count double
    }

    public function test_gateway_secrets_are_encrypted_and_never_sent_back(): void
    {
        $p = $this->httpGateway();
        $this->assertTrue($p->is_active, 'first gateway becomes active');
        $raw = DB::table('message_providers')->where('id', $p->id)->value('config');
        $this->assertStringNotContainsString('SECRET-KEY-123', $raw);

        $page = $this->get($this->url('communication/sms-settings'))->assertOk();
        $this->assertStringNotContainsString('SECRET-KEY-123', $page->getContent());
        $page->assertInertia(fn (Assert $a) => $a->where('providers.0.config.has_params', true)->where('providers.0.config.params_keys', ['api_key', 'mask', 'to', 'msg']));

        // Saving without re-entering the fields keeps them.
        $this->put($this->url("communication/providers/{$p->id}"), ['name' => 'PK SMS 2', 'url' => 'https://sms.example.pk/api/send', 'method' => 'GET', 'body_format' => 'form', 'phone_format' => 'intl', 'params' => ''])->assertSessionHasNoErrors();
        $this->assertStringContainsString('SECRET-KEY-123', $p->fresh()->config['params']);
        // {to} and {message} are required in the fields.
        $this->post($this->url('communication/providers'), ['driver' => 'http', 'name' => 'Bad', 'url' => 'https://x.pk', 'method' => 'GET', 'body_format' => 'form', 'phone_format' => 'intl', 'params' => 'key=1'])->assertSessionHasErrors('params');
    }

    public function test_bulk_sms_to_parents_merges_siblings_and_sends_through_gateway(): void
    {
        $this->httpGateway();
        Http::fake(['sms.example.pk/*' => Http::sequence()->push(['status' => 'OK', 'id' => 'm-1'])->push(['status' => 'OK', 'id' => 'm-2'])]);
        $payload = ['audience' => ['type' => 'parents', 'class_ids' => [], 'one_per_phone' => true], 'body' => 'Dear {guardian_name}, {student_name} — PTM on Saturday. {school_name}', 'channel' => 'sms', 'title' => 'PTM'];

        $this->postJson($this->url('communication/preview'), $payload)->assertOk()
            ->assertJsonPath('count', 2)->assertJsonPath('samples.0.body', fn ($b) => str_contains($b, 'Ahmed & Sara'));

        $this->post($this->url('communication/send'), $payload)->assertRedirectContains('/communication/outbox/');
        $batch = $this->inTenant(fn () => MessageBatch::query()->firstOrFail());
        $this->assertSame([2, 2, 0, 'done'], [$batch->total, $batch->sent, $batch->failed, $batch->status]);
        $this->assertEqualsWithDelta(3.0, $batch->estimated_cost, 0.01);
        $msgs = $this->inTenant(fn () => Message::query()->orderBy('id')->get());
        $this->assertSame(['sent', 'sent'], $msgs->pluck('status')->all());
        $this->assertSame(['m-1', 'm-2'], $msgs->pluck('provider_message_id')->all());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'to=923001110001') && str_contains(urldecode($r->url()), 'Ahmed & Sara') && str_contains($r->url(), 'mask=ALNOOR'));
        $this->get($this->url("communication/outbox/{$batch->id}"))->assertOk()->assertInertia(fn (Assert $a) => $a->component('tenant/communication/batch')->has('messages.data', 2));

        // Separate messages per child when not merged.
        $payload['audience']['one_per_phone'] = false;
        $this->postJson($this->url('communication/preview'), $payload)->assertJsonPath('count', 3);
    }

    public function test_failed_sms_is_reported_and_can_be_retried(): void
    {
        $this->httpGateway();
        Http::fake(['sms.example.pk/*' => Http::sequence()->push('ERROR: low balance')->push('ERROR: low balance')->push('OK 1')->push('OK 2')]);
        $this->post($this->url('communication/send'), ['audience' => ['type' => 'custom', 'numbers' => "0300-1234567, 0333 7654321\nnot-a-number"], 'body' => 'Hello', 'channel' => 'sms'])->assertRedirect();
        $batch = $this->inTenant(fn () => MessageBatch::query()->firstOrFail());
        $this->assertSame([2, 0, 2], [$batch->total, $batch->sent, $batch->failed]);
        $this->assertStringContainsString('did not confirm', $this->inTenant(fn () => Message::query()->first()->error));

        $this->post($this->url("communication/outbox/{$batch->id}/retry"))->assertSessionHasNoErrors();
        $this->assertSame(2, $batch->fresh()->sent);
    }

    public function test_android_gateway_send_and_signed_delivery_webhook(): void
    {
        $this->post($this->url('communication/providers'), ['driver' => 'android_gateway', 'name' => 'Office phone', 'username' => 'ABCD12', 'password' => 'pw-secret', 'signing_key' => 'sign-key', 'sim_number' => 2])->assertSessionHasNoErrors();
        $p = $this->inTenant(fn () => MessageProvider::query()->firstOrFail());
        Http::fake(['api.sms-gate.app/*' => Http::response(['id' => 'and-77', 'state' => 'Pending'], 202)]);
        $this->post($this->url('communication/single'), ['to' => '0300 1110001', 'body' => 'Fee reminder', 'channel' => 'sms', 'student_id' => $this->students['Ahmed']])->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.sms-gate.app/3rdparty/v1/messages' && $r['phoneNumbers'] === ['+923001110001'] && $r['textMessage']['text'] === 'Fee reminder' && $r['simNumber'] === 2 && $r->hasHeader('Authorization', 'Basic '.base64_encode('ABCD12:pw-secret')));
        $m = $this->inTenant(fn () => Message::query()->firstOrFail());
        $this->assertSame(['sent', 'and-77'], [$m->status, $m->provider_message_id]);

        $hook = "/webhooks/sms/{$p->uuid}/{$p->webhook_token}";
        $body = json_encode(['deviceId' => 'd1', 'event' => 'sms:delivered', 'id' => 'e1', 'webhookId' => 'w1', 'payload' => ['messageId' => 'and-77', 'recipient' => '+923001110001', 'deliveredAt' => now()->toIso8601String()]]);
        $ts = (string) time();
        $call = fn (string $sig, string $url) => $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $sig, 'HTTP_X_TIMESTAMP' => $ts], $body);

        $call(hash_hmac('sha256', $body.$ts, 'wrong'), $hook)->assertStatus(422);
        $call(hash_hmac('sha256', $body.$ts, 'sign-key'), "/webhooks/sms/{$p->uuid}/".str_repeat('x', 48))->assertNotFound();
        $call(hash_hmac('sha256', $body.$ts, 'sign-key'), $hook)->assertOk()->assertJson(['matched' => true]);
        $this->assertSame('delivered', $m->fresh()->status);
        $this->assertNotNull($m->fresh()->delivered_at);
    }

    public function test_http_gateway_delivery_report(): void
    {
        $p = $this->httpGateway();
        Http::fake(['sms.example.pk/*' => Http::response(['status' => 'OK', 'id' => 'X9'])]);
        $this->post($this->url('communication/single'), ['to' => '03001110001', 'body' => 'Hi', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->post("/webhooks/sms/{$p->uuid}/{$p->webhook_token}", ['msgid' => 'X9', 'status' => 'UNDELIV'])->assertOk();
        $this->assertSame('failed', $this->inTenant(fn () => Message::query()->first()->status));
    }

    public function test_absence_alert_sms_when_enabled(): void
    {
        $this->httpGateway();
        Http::fake(['sms.example.pk/*' => Http::response(['status' => 'OK', 'id' => 'a1'])]);
        $this->put($this->url('settings/attendance'), ['lock_after_submit' => true, 'allow_late' => true, 'notify_absent' => true])->assertSessionHasNoErrors();
        $marks = fn () => [$this->students['Ahmed'] => ['status' => 'absent'], $this->students['Sara'] => ['status' => 'present'], $this->students['Bilal'] => ['status' => 'present']];

        // SMS switched off: nothing is sent.
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-09', 'marks' => $marks()])->assertSessionHasNoErrors(); // yesterday: never alerts
        $this->assertSame(0, $this->inTenant(fn () => Message::query()->count()));

        $this->put($this->url('settings/notifications'), ['sms_enabled' => true, 'whatsapp_enabled' => false, 'fee_reminders' => false, 'fee_reminder_day' => 10, 'sms_language' => 'en'])->assertSessionHasNoErrors();
        $this->post($this->url("attendance/sections/{$this->a->id}"), ['date' => '2026-12-10', 'marks' => $marks()])->assertSessionHasNoErrors();
        $msg = $this->inTenant(fn () => Message::query()->firstOrFail());
        $this->assertSame('+923001110001', $msg->to);
        $this->assertStringContainsString('Ahmed (Class 3 – A) is absent from school today, 10 Dec 2026', $msg->body);
        $this->assertSame('absent_alert', $msg->batch->source);
    }

    public function test_whatsapp_click_to_send_is_tracked_as_opened(): void
    {
        $this->post($this->url('communication/send'), ['audience' => ['type' => 'parents', 'one_per_phone' => true], 'body' => 'Hello {guardian_name}', 'channel' => 'whatsapp'])->assertRedirect();
        $batch = $this->inTenant(fn () => MessageBatch::query()->firstOrFail());
        $this->get($this->url("communication/outbox/{$batch->id}"))->assertInertia(fn (Assert $a) => $a->where('messages.data.0.wa', fn ($u) => str_starts_with($u, 'https://wa.me/923001110001?text=Hello%20Father')));
        $m = $this->inTenant(fn () => Message::query()->first());
        $this->postJson($this->url("communication/messages/{$m->id}/opened"))->assertOk();
        $this->assertSame('manual', $m->fresh()->status);
    }

    public function test_sms_requires_a_gateway(): void
    {
        $this->post($this->url('communication/send'), ['audience' => ['type' => 'custom', 'numbers' => '03001234567'], 'body' => 'Hi', 'channel' => 'sms'])->assertSessionHasErrors('channel');
    }

    public function test_notices_notify_the_audience_and_show_in_portal(): void
    {
        $parent = $this->parentUser('Bilal');
        $teacher = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $this->post($this->url('notices'), ['title' => 'Winter vacation', 'body' => 'School closed 20–31 Dec.', 'audience' => 'everyone', 'publish_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->post($this->url('notices'), ['title' => 'Staff meeting', 'body' => 'Monday 2 pm.', 'audience' => 'staff', 'publish_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->post($this->url('notices'), ['title' => 'Sports day', 'body' => 'Next week.', 'audience' => 'parents', 'publish_on' => '2026-12-12'])->assertSessionHasNoErrors();

        $this->assertSame(2, $this->inTenant(fn () => UserNotification::query()->where('user_id', $teacher->id)->count()));
        $this->assertSame(['Winter vacation'], $this->inTenant(fn () => UserNotification::query()->where('user_id', $parent->id)->pluck('title')->all()));
        $this->assertSame(0, $this->inTenant(fn () => UserNotification::query()->where('user_id', $this->owner->id)->count()), 'the author is not notified');

        // Bell
        $this->actingAs($parent)->getJson($this->url('notifications'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Winter vacation');
        $this->postJson($this->url('notifications/read'))->assertOk();
        $this->getJson($this->url('notifications'))->assertJsonPath('unread', 0);
        // Portal: parent sees the public notice, not the staff one or the scheduled one.
        $this->get($this->url('portal'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('notices', 1)->where('notices.0.title', 'Winter vacation')->has('portal.children', 1));
        $this->get($this->url('notices'))->assertForbidden();

        // The scheduled notice is announced by the daily job on its day.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00', 'Asia/Karachi'));
        $this->artisan('taleem:daily-communication')->assertSuccessful();
        $this->assertSame(1, $this->inTenant(fn () => UserNotification::query()->where('user_id', $parent->id)->where('title', 'Sports day')->count()));
        $this->assertNotNull($this->inTenant(fn () => Notice::query()->where('title', 'Sports day')->value('notified_at')));
    }

    public function test_templates_crud_and_system_templates_protected(): void
    {
        $this->get($this->url('communication/templates'))->assertOk()->assertInertia(fn (Assert $a) => $a->has('templates', count(MessageTemplate::SYSTEM)));
        $tpl = $this->inTenant(fn () => MessageTemplate::query()->where('key', 'absent_alert')->firstOrFail());
        $this->delete($this->url("communication/templates/{$tpl->id}"))->assertSessionHasErrors('template');
        $this->post($this->url('communication/templates'), ['name' => 'Eid holidays', 'body_ur' => 'عید کی چھٹیاں'])->assertSessionHasNoErrors();
        $this->post($this->url('communication/templates'), ['name' => 'Empty'])->assertSessionHasErrors('body_en');
    }

    public function test_permissions_isolation_and_module_gate(): void
    {
        $p = $this->httpGateway();
        $teacher = $this->makeStaff($this->school, 'teacher', ['user_type' => User::TYPE_TEACHER]);
        $this->actingAs($teacher)->get($this->url('communication/sms-settings'))->assertForbidden();
        $this->post($this->url('communication/send'), ['audience' => ['type' => 'staff'], 'body' => 'x', 'channel' => 'sms'])->assertForbidden();
        $this->get($this->url('notices'))->assertOk();

        [, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner)->put("/app/other/communication/providers/{$p->id}", ['name' => 'x'])->assertNotFound();
        $this->get('/app/other/communication/sms-settings')->assertOk()->assertInertia(fn (Assert $a) => $a->has('providers', 0));

        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'max_students' => 100, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $plan->syncModules(['students']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->actingAs($this->owner)->get($this->url('notices'))->assertForbidden();
        $this->get($this->url('communication/compose'))->assertForbidden();
    }
}
