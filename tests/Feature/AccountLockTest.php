<?php

namespace Tests\Feature;

use App\Core\Auth\AccountLock;
use App\Core\Settings\PlatformSettings;
use App\Http\Controllers\Tenant\UserController;
use App\Models\AuditLog;
use App\Models\Communication\UserNotification;
use App\Notifications\LoginAlert;
use App\Notifications\SecurityAlert;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountLockTest extends TestCase
{
    private function wrong(string $slug, string $login, int $times = 1, string $password = 'wrong-password'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post("/app/{$slug}/login", ['login' => $login, 'password' => $password]);
        }
    }

    private function assertLockedMessage(string $slug, string $login, string $password): void
    {
        $this->post("/app/{$slug}/login", ['login' => $login, 'password' => $password])->assertSessionHasErrors(['login' => AccountLock::message()]);
    }

    public function test_three_wrong_passwords_email_the_person_and_the_alert_address_five_lock_the_account(): void
    {
        Notification::fake();
        app(PlatformSettings::class)->set('security.alert_email', 'boss@gmail.test');
        [$school, $owner] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => 'teacher@school.test']);

        $this->wrong($school->slug, 'teacher@school.test', 2);
        Notification::assertNothingSent();
        $this->assertSame(2, $teacher->fresh()->failed_logins);

        $this->wrong($school->slug, 'teacher@school.test');
        Notification::assertSentTo($teacher, LoginAlert::class, fn ($n) => $n->stage === 'warning');
        Notification::assertSentTo(new AnonymousNotifiable, SecurityAlert::class, fn ($n, $c, $notifiable) => $n->stage === 'warning' && $notifiable->routes['mail'] === ['boss@gmail.test']);
        $this->assertNull($teacher->fresh()->locked_at);

        $this->wrong($school->slug, 'teacher@school.test', 2);
        $this->assertNotNull($teacher->fresh()->locked_at);
        Notification::assertSentTo($teacher, LoginAlert::class, fn ($n) => $n->stage === 'locked');
        Notification::assertSentTo(new AnonymousNotifiable, SecurityAlert::class, fn ($n) => $n->stage === 'locked');
        Notification::assertSentToTimes($teacher, LoginAlert::class, 2); // exactly two emails to the person
        $this->assertTrue(AuditLog::query()->where('action', 'account_locked')->where('auditable_id', $teacher->id)->exists());

        // The school's owner is told in the bell.
        $this->assertTrue(UserNotification::withoutGlobalScopes()->where('user_id', $owner->id)->where('type', 'security')->exists());

        // Even the right password is refused now, with a clear message.
        $this->assertLockedMessage($school->slug, 'teacher@school.test', 'password');
        $this->assertGuest();

        // The phone app is locked too.
        $this->postJson('/api/v1/auth/login', ['school' => $school->slug, 'login' => 'teacher@school.test', 'password' => 'password', 'device_name' => 'Phone'])
            ->assertStatus(422)->assertJsonPath('errors.login.0', AccountLock::message());
    }

    public function test_forgot_password_unlocks_the_account(): void
    {
        Notification::fake();
        [$school] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => 'teacher@school.test']);
        $this->wrong($school->slug, 'teacher@school.test', 5);
        $this->assertTrue($teacher->fresh()->isLocked());

        $token = Password::createToken($teacher->fresh());
        $this->post('/reset-password', ['token' => $token, 'email' => 'teacher@school.test', 'password' => 'New-Pass-2026!x', 'password_confirmation' => 'New-Pass-2026!x'])->assertRedirect();

        $fresh = $teacher->fresh();
        $this->assertFalse($fresh->isLocked());
        $this->assertSame(0, $fresh->failed_logins);
        $this->travel(61)->seconds(); // the 1-minute speed limit from the wrong tries has passed
        $this->post("/app/{$school->slug}/login", ['login' => 'teacher@school.test', 'password' => 'New-Pass-2026!x'])->assertRedirect();
        $this->assertAuthenticatedAs($fresh);
    }

    public function test_a_school_reset_unlocks_and_people_without_email_get_no_email(): void
    {
        Notification::fake();
        [$school] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => null, 'username' => 'sana']);
        $this->wrong($school->slug, 'sana', 5);
        $this->assertTrue($teacher->fresh()->isLocked());
        Notification::assertNotSentTo($teacher, LoginAlert::class);

        UserController::applyReset($teacher->fresh(), 'Reset-Pass-2026!');
        $this->assertFalse($teacher->fresh()->isLocked());
    }

    public function test_a_right_password_or_a_quiet_day_starts_the_count_again(): void
    {
        Notification::fake();
        [$school] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => 'teacher@school.test']);

        $this->wrong($school->slug, 'teacher@school.test', 2);
        $this->post("/app/{$school->slug}/login", ['login' => 'teacher@school.test', 'password' => 'password']);
        $this->post('/logout');
        $this->assertSame(0, $teacher->fresh()->failed_logins);

        // Two today, three more two days later: never 5 within 24 hours, so not locked.
        $this->wrong($school->slug, 'teacher@school.test', 2);
        $this->travel(2)->days();
        Cache::flush(); // speed limits have long expired by then
        $this->wrong($school->slug, 'teacher@school.test', 2);
        $this->assertFalse($teacher->fresh()->isLocked());
        $this->assertSame(2, $teacher->fresh()->failed_logins);
    }

    public function test_unknown_logins_show_the_same_lock_message_so_accounts_cannot_be_discovered(): void
    {
        Notification::fake();
        [$school] = $this->makeInstitution();
        $this->wrong($school->slug, 'nobody@school.test', 5);
        $this->assertLockedMessage($school->slug, 'nobody@school.test', 'anything');
        Notification::assertNothingSent();
    }

    public function test_tools_and_fast_tries_are_recognised(): void
    {
        $now = now();
        $at = fn (int $s) => $now->copy()->addSeconds($s)->toIso8601String();
        $this->assertSame('attack', AccountLock::assess([['at' => $at(0), 'ip' => '1.1.1.1', 'device' => AccountLock::device('curl/8.4.0')]])['level']);
        $this->assertSame('Script or tool', AccountLock::device('python-requests/2.31'));
        $this->assertSame('Chrome on Windows', AccountLock::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'));
        $this->assertSame('attack', AccountLock::assess([['at' => $at(0), 'ip' => '1.1.1.1', 'device' => 'Chrome on Windows'], ['at' => $at(5), 'ip' => '2.2.2.2', 'device' => 'Chrome on Windows'], ['at' => $at(9), 'ip' => '3.3.3.3', 'device' => 'Chrome on Windows']])['level']);
        $this->assertSame('suspicious', AccountLock::assess(array_map(fn ($i) => ['at' => $at($i), 'ip' => '1.1.1.1', 'device' => 'Chrome on Windows'], [0, 1, 2, 3, 4]))['level']);
        $this->assertSame('forgot', AccountLock::assess(array_map(fn ($i) => ['at' => $at($i * 40), 'ip' => '1.1.1.1', 'device' => 'Chrome on Android'], [0, 1, 2, 3, 4]))['level']);

        // A login tried with a script is recorded as such.
        Notification::fake();
        [$school] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => 'teacher@school.test']);
        $this->withHeader('User-Agent', 'curl/8.4.0')->post("/app/{$school->slug}/login", ['login' => 'teacher@school.test', 'password' => 'x']);
        $this->assertSame('Script or tool', $teacher->fresh()->failed_login_log[0]['device']);
    }

    public function test_super_admin_alert_emails_are_capped_per_hour(): void
    {
        Notification::fake();
        app(PlatformSettings::class)->set('security.alert_email', 'boss@gmail.test');
        [$school] = $this->makeInstitution();
        $a = $this->makeStaff($school, 'teacher', ['email' => 'a@school.test']);
        $b = $this->makeStaff($school, 'teacher', ['email' => 'b@school.test']);
        Cache::put('security-alerts:'.now()->format('YmdH'), AccountLock::ALERT_EMAILS_PER_HOUR, now()->addHour());

        $this->wrong($school->slug, 'a@school.test', 3);
        Notification::assertSentTo(new AnonymousNotifiable, SecurityAlert::class, fn ($n) => $n->flood === true && $n->userId === $a->id);
        $this->wrong($school->slug, 'b@school.test', 3);
        Notification::assertNotSentTo(new AnonymousNotifiable, SecurityAlert::class, fn ($n) => $n->userId === $b->id);
        Notification::assertSentTo($b, LoginAlert::class); // the person is still told
    }

    public function test_security_page_lists_locked_accounts_and_super_admin_can_unlock_or_send_a_link(): void
    {
        Notification::fake();
        [$school, $owner] = $this->makeInstitution();
        $teacher = $this->makeStaff($school, 'teacher', ['email' => 'teacher@school.test']);
        $this->wrong($school->slug, 'teacher@school.test', 5);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/security')->where('locked.0.id', $teacher->id)->where('locked.0.failed', 5)->has('locked.0.tries', 5)->has('locked.0.assessment.summary'));

        $this->actingAs($admin)->post("/admin/security/{$teacher->id}/reset-link")->assertRedirect();
        Notification::assertSentTo($teacher, ResetPassword::class);

        $this->actingAs($admin)->post("/admin/security/{$teacher->id}/unlock")->assertRedirect();
        $this->assertFalse($teacher->fresh()->isLocked());
        $this->assertTrue(AuditLog::query()->where('action', 'account_unlocked')->where('auditable_id', $teacher->id)->exists());

        $this->actingAs($owner)->get('/admin/security')->assertNotFound(); // the admin area is hidden from schools
    }

    public function test_alert_address_is_set_in_settings(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put('/admin/settings', ['alert_email' => 'Boss@Gmail.test'])->assertSessionHasNoErrors();
        $this->assertSame(['boss@gmail.test'], AccountLock::alertRecipients());
        $this->actingAs($admin)->put('/admin/settings', ['alert_email' => 'not-an-email'])->assertSessionHasErrors('alert_email');
        $this->actingAs($admin)->put('/admin/settings', ['alert_email' => ''])->assertSessionHasNoErrors();
        $this->assertContains($admin->email, AccountLock::alertRecipients()); // empty: every super admin
    }
}
