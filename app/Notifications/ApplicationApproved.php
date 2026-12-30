<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use App\Models\Institution;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Welcome email with a secure link to set the owner's password (valid 7 days). */
class ApplicationApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Institution $institution, public string $setPasswordUrl, public ?int $trialDays) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('welcome');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(EmailTemplates::class)->make('welcome', self::content(
            $this->institution->name, $this->trialDays, $this->setPasswordUrl, route('tenant.login', ['institution' => $this->institution->slug]),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $school, ?int $trialDays, string $setPasswordUrl, string $loginUrl): array
    {
        $app = config('app.name');

        return [
            'subject' => "Welcome to {$app} — {$school} is ready",
            'preheader' => 'Choose your password and sign in to your school.',
            'heading' => "Welcome to {$app}!",
            'subtitle' => "We are glad to have {$school} with us. Let’s get you started.",
            'section' => 'Your account is ready',
            'lines' => [
                "Good news: **{$school}** has been approved and your account is ready.".($trialDays ? " Your {$trialDays}-day free trial starts the first time you sign in." : ''),
                'First, choose your password with the button below.',
            ],
            'button' => ['Choose my password', $setPasswordUrl],
            'facts' => ['Your school’s sign-in page' => $loginUrl],
            'after' => ['Save that sign-in address: you, your staff, parents and students all sign in there.'],
            'note' => 'The password link works for 7 days. If it has expired, use “Forgot password” on the sign-in page.',
        ];
    }
}
