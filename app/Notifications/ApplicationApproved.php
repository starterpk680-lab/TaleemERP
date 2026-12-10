<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your TaleemERP account is ready')
            ->greeting('Welcome to TaleemERP!')
            ->line('**'.$this->institution->name.'** has been approved.'.($this->trialDays ? " Your {$this->trialDays}-day free trial starts the first time you sign in." : ''))
            ->line('Click below to choose your password. The link is valid for 7 days.')
            ->action('Set my password', $this->setPasswordUrl)
            ->line('Your school address: '.route('tenant.login', ['institution' => $this->institution->slug]));
    }
}
