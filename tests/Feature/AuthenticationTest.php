<?php

namespace Tests\Feature;

use App\Core\Auth\AccountLock;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_login_pages_render(): void
    {
        [$a] = $this->makeInstitution('School A');

        $this->get('/login')->assertOk();
        $this->get("/app/{$a->slug}/login")->assertOk();
        $this->get('/forgot-password')->assertOk();
    }

    public function test_super_admin_signs_in_and_lands_on_admin_dashboard(): void
    {
        $admin = $this->superAdmin();

        $this->post('/login', ['login' => $admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();
    }

    public function test_owner_signs_in_with_email_and_lands_on_school_dashboard(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');

        $this->post('/login', ['login' => strtoupper($owner->email), 'password' => 'password'])
            ->assertRedirect("/app/{$a->slug}/dashboard");
    }

    public function test_staff_can_sign_in_on_school_page_with_username_or_phone(): void
    {
        [$a] = $this->makeInstitution('School A');
        $staff = $this->makeStaff($a, 'teacher', ['email' => null, 'username' => 'sana', 'phone' => '+923451112233']);

        $this->post("/app/{$a->slug}/login", ['login' => 'sana', 'password' => 'password'])->assertRedirect("/app/{$a->slug}/dashboard");
        $this->assertAuthenticatedAs($staff);
        $this->post('/logout');

        $this->post("/app/{$a->slug}/login", ['login' => '0345-1112233', 'password' => 'password'])->assertRedirect("/app/{$a->slug}/dashboard");
        $this->assertAuthenticatedAs($staff);
    }

    public function test_username_from_another_school_does_not_work(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $this->makeStaff($b, 'teacher', ['email' => null, 'username' => 'ali']);

        $this->post("/app/{$a->slug}/login", ['login' => 'ali', 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected_with_a_generic_message_and_audited(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        $this->post('/login', ['login' => $owner->email, 'password' => 'wrong'])->assertSessionHasErrors(['login' => __('auth.failed')]);
        $this->assertGuest();
        $this->assertTrue(AuditLog::query()->where('action', 'login_failed')->where('user_id', $owner->id)->exists());
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        [$a] = $this->makeInstitution('School A');
        $staff = $this->makeStaff($a, 'teacher', ['status' => User::STATUS_INACTIVE]);

        $this->post('/login', ['login' => $staff->email, 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_user_deactivated_while_signed_in_is_logged_out(): void
    {
        [$a] = $this->makeInstitution('School A');
        $staff = $this->makeStaff($a, 'teacher');
        $this->actingAs($staff);
        $staff->forceFill(['status' => User::STATUS_LOCKED])->save();

        $this->get("/app/{$a->slug}/dashboard")->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => $owner->email, 'password' => 'wrong']);
        }

        // Five wrong passwords lock the account: even the right one is refused (AccountLockTest).
        $response = $this->post('/login', ['login' => $owner->email, 'password' => 'password']);
        $response->assertSessionHasErrors(['login' => AccountLock::message()]);
        $this->assertGuest();
    }

    public function test_successful_login_is_audited_and_recorded(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        $this->post('/login', ['login' => $owner->email, 'password' => 'password']);

        $this->assertNotNull($owner->fresh()->last_login_at);
        $this->assertTrue(AuditLog::query()->where('action', 'login')->where('user_id', $owner->id)->exists());
    }

    public function test_guests_are_sent_to_the_right_login_page(): void
    {
        [$a] = $this->makeInstitution('School A');

        $this->get("/app/{$a->slug}/dashboard")->assertRedirect("/app/{$a->slug}/login");
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_logout_returns_school_users_to_their_school_login(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');

        $this->actingAs($owner)->post('/logout')->assertRedirect("/app/{$a->slug}/login");
        $this->assertGuest();
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        [$a] = $this->makeInstitution('School A');
        $staff = $this->makeStaff($a, 'teacher', ['must_change_password' => true]);

        $this->actingAs($staff)->get("/app/{$a->slug}/dashboard")->assertRedirect('/password/change');

        $this->put('/password/change', ['password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasErrors('password');
        $this->put('/password/change', ['password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])->assertRedirect("/app/{$a->slug}/dashboard");
        $this->assertFalse($staff->fresh()->must_change_password);
    }

    public function test_password_reset_link_and_reset(): void
    {
        Notification::fake();
        [, $owner] = $this->makeInstitution('School A');

        $this->post('/forgot-password', ['email' => $owner->email])->assertSessionHas('status');

        Notification::assertSentTo($owner, ResetPassword::class, function (ResetPassword $n) use ($owner) {
            $this->post('/reset-password', [
                'token' => $n->token,
                'email' => $owner->email,
                'password' => 'BrandNew123',
                'password_confirmation' => 'BrandNew123',
            ])->assertRedirect('/login');

            return true;
        });

        $this->post('/login', ['login' => $owner->email, 'password' => 'BrandNew123'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status')->assertSessionHasNoErrors();
    }
}
