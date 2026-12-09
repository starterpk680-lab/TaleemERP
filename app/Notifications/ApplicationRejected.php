<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your TaleemERP application')
            ->greeting('Assalam-o-Alaikum '.$this->application->contact_person.',')
            ->line('Thank you for your interest in TaleemERP. We are unable to approve the application for '.$this->application->institution_name.' at this time.')
            ->line('Reason: '.$this->application->rejection_reason)
            ->line('If you have questions, simply reply to this email.');
    }
}
