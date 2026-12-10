<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('We received your TaleemERP application')
            ->greeting('Assalam-o-Alaikum '.$this->application->contact_person.',')
            ->line('Thank you for registering **'.$this->application->institution_name.'** with TaleemERP.')
            ->line('Our team will review your application and may call you on '.PhoneNumber::display($this->application->phone).'. Your free trial starts as soon as your account is approved.')
            ->line('Your application reference: **'.$this->application->reference().'** — quote it if you contact us.');
    }
}
