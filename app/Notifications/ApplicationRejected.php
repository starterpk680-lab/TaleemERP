<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use App\Models\InstitutionApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public InstitutionApplication $application) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('application_rejected');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->application;

        return app(EmailTemplates::class)->make('application_rejected', self::content((string) $a->contact_person, (string) $a->institution_name, (string) $a->rejection_reason));
    }

    /** @return array<string, mixed> */
    public static function content(string $person, string $school, string $reason): array
    {
        $app = config('app.name');

        return [
            'subject' => "About your {$app} application",
            'preheader' => "An update on the application for {$school}.",
            'heading' => 'About your application',
            'greeting' => "Assalam-o-Alaikum {$person},",
            'lines' => ["Thank you for your interest in {$app}. We are unable to approve the application for **{$school}** at this time."],
            'facts' => ['Reason' => $reason],
            'after' => ['If something has changed, or you have questions, simply reply to this email — we are happy to help.'],
        ];
    }
}
