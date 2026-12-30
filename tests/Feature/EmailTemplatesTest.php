<?php

namespace Tests\Feature;

use App\Core\Mail\EmailTemplates;
use App\Core\Settings\PlatformSettings;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\User;
use App\Notifications\ApplicationApproved;
use App\Notifications\ApplicationReceived;
use App\Notifications\EmailTemplateTest;
use App\Notifications\SubscriptionNotice;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailTemplatesTest extends TestCase
{
    public function test_every_email_renders_in_the_branded_design_with_a_text_version(): void
    {
        config(['taleem.contact.email' => 'support@school-erp.test']);
        $t = app(EmailTemplates::class);
        foreach (array_keys(EmailTemplates::TEMPLATES) as $key) {
            $content = $t->sample($key);
            $html = $t->html($key, $content);
            $this->assertStringContainsString(e($content['subject']), $html, $key);
            $this->assertStringContainsString('apple-touch-icon.png', $html, $key); // brand mark
            $this->assertStringContainsString('/images/email/'.EmailTemplates::ART[$key].'.png', $html, $key);
            $this->assertFileExists(public_path('images/email/'.EmailTemplates::ART[$key].'.png'));
            $this->assertStringNotContainsString('**', $html, $key);               // bold converted

            $mail = $t->make($key, $content);
            $this->assertSame(['emails.branded', 'emails.branded-text'], [$mail->view[0], $mail->view[1]], $key);
            $text = view('emails.branded-text', $mail->viewData)->render();
            $this->assertSame(strip_tags($text), $text, "{$key}: plain-text version has no HTML");
            $this->assertStringContainsString($content['subject'] === '' ? '' : ($content['heading'] ?? $content['subject']), $text, $key);
            if (EmailTemplates::TEMPLATES[$key]['audience'] === 'school') {
                $this->assertSame('support@school-erp.test', $mail->replyTo[0][0], $key);
            }
        }
    }

    public function test_school_text_cannot_inject_html(): void
    {
        $html = app(EmailTemplates::class)->html('welcome', ApplicationApproved::content('<script>alert(1)</script> School', 7, 'https://x.test/p', 'https://x.test/l'));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_switching_off_stops_the_email_and_required_ones_stay_on(): void
    {
        $admin = $this->superAdmin();
        $application = new InstitutionApplication(['institution_name' => 'X', 'email' => 'a@b.test']);
        $this->assertSame(['mail'], (new ApplicationReceived($application))->via(new \stdClass));

        $this->actingAs($admin)->put('/admin/emails/application_received', ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertSame([], (new ApplicationReceived($application))->via(new \stdClass));
        $this->actingAs($admin)->put('/admin/emails/subscription_paused', ['enabled' => false]);
        $this->assertSame([], (new SubscriptionNotice(new Institution, 'locked', null))->via(new \stdClass));
        $this->assertSame(['mail'], (new SubscriptionNotice(new Institution, 'expiring_3', null))->via(new \stdClass));

        // "Confirm email address" is the same switch as Settings → Security → Require email verification.
        $settings = app(PlatformSettings::class);
        $this->actingAs($admin)->put('/admin/emails/verify_email', ['enabled' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $settings->get('auth.require_email_verification'));
        $this->actingAs($admin)->put('/admin/emails/verify_email', ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $settings->get('auth.require_email_verification'));
        $this->assertFalse(app(EmailTemplates::class)->enabled('verify_email'));

        $this->actingAs($admin)->put('/admin/emails/password_reset', ['enabled' => false])->assertStatus(422);
        $this->assertTrue(app(EmailTemplates::class)->enabled('password_reset'));
        $this->actingAs($admin)->put('/admin/emails/application_received', ['enabled' => true]);
        $this->assertSame(['mail'], (new ApplicationReceived($application))->via(new \stdClass));
    }

    public function test_password_reset_and_verification_use_the_design(): void
    {
        $user = User::factory()->make(['name' => 'Ahmed Raza', 'email' => 'ahmed@example.test']);
        $reset = (new ResetPassword('tok123'))->toMail($user);
        $this->assertSame('emails.branded', $reset->view[0]);
        $this->assertStringContainsString('tok123', $reset->viewData['button'][1]);
        $this->assertSame('Assalam-o-Alaikum Ahmed Raza,', $reset->viewData['greeting']);

        $user->id = 99;
        $verify = (new VerifyEmail)->toMail($user);
        $this->assertSame('emails.branded', $verify->view[0]);
    }

    public function test_admin_page_preview_and_test_send(): void
    {
        Notification::fake();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/emails')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/emails/index')
            ->has('templates', count(EmailTemplates::TEMPLATES))
            ->where('templates.3.key', 'password_reset')->where('templates.3.required', true)
            ->has('deliverability'));
        $this->get('/admin/emails/welcome/preview')->assertOk()->assertSee('Choose my password')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/admin/emails/nonsense/preview')->assertNotFound();
        $this->post('/admin/emails/payment_approved/test')->assertSessionHas('toast');
        Notification::assertSentOnDemand(EmailTemplateTest::class, fn ($n, $channels, $notifiable) => $n->key === 'payment_approved' && $notifiable->routes['mail'] === $admin->email);

        // Schools never reach it.
        [, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner)->get('/admin/emails')->assertNotFound();
        $this->actingAs($owner)->get('/admin/emails/welcome/preview')->assertNotFound();
    }
}
