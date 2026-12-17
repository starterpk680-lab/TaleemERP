<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use App\Core\Phone\PhoneNumber;
use App\Models\InstitutionApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the applicant right after they submit the registration form. */
class ApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public InstitutionApplication $application) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('application_received');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->application;

        return app(EmailTemplates::class)->make('application_received', self::content(
            (string) $a->contact_person, (string) $a->institution_name, (string) PhoneNumber::display($a->phone), $a->reference(),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $person, string $school, string $phone, string $reference): array
    {
        $app = config('app.name');

        return [
            'subject' => "We received your {$app} application",
            'preheader' => "Reference {$reference}. We will be in touch soon.",
            'heading' => 'Thank you for registering',
            'subtitle' => "We have received your application for {$school}.",
            'greeting' => "Assalam-o-Alaikum {$person},",
            'lines' => [
                "Thank you for choosing {$app} for **{$school}**.",
                "Our team will review it shortly and may call you on {$phone}. Your free trial starts as soon as your account is approved.",
            ],
            'facts' => ['Application reference' => $reference, 'School' => $school],
            'note' => 'Please quote your reference if you contact us.',
        ];
    }
}
