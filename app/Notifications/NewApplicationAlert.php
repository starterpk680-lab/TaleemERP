<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->application;

        return (new MailMessage)
            ->subject('New application: '.$a->institution_name)
            ->line("{$a->institution_name} ({$a->city}) has applied to join TaleemERP.")
            ->line('Contact: '.$a->contact_person.' · '.PhoneNumber::display($a->phone).' · '.$a->email)
            ->action('Review application', route('admin.applications.show', $a));
    }
}
