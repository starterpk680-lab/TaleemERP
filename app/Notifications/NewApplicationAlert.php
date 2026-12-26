<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use App\Core\Phone\PhoneNumber;
use App\Models\InstitutionApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to Super Admins when a new institution applies. */
class NewApplicationAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public InstitutionApplication $application) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('new_application_alert');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->application;

        return app(EmailTemplates::class)->make('new_application_alert', self::content(
            (string) $a->institution_name, (string) $a->city, (string) $a->contact_person, (string) PhoneNumber::display($a->phone), (string) $a->email, route('admin.applications.show', $a),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $school, string $city, string $person, string $phone, string $email, string $url): array
    {
        return [
            'subject' => 'New application: '.$school,
            'preheader' => "{$school} ({$city}) wants to join.",
            'heading' => 'A new school has applied',
            'lines' => ["**{$school}** ({$city}) has applied to join ".config('app.name').'.'],
            'facts' => ['Contact person' => $person, 'Phone' => $phone, 'Email' => $email],
            'button' => ['Review application', $url],
        ];
    }
}
