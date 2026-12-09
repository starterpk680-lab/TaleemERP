<?php

namespace App\Notifications;

use App\Models\Institution;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Expiry reminders (7/3/1 days), expired (grace) and locked notices. */
class SubscriptionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Institution $institution, public string $kind, public ?string $date) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->institution->name;
        $url = route('tenant.billing', ['institution' => $this->institution->slug]);

        return match (true) {
            str_starts_with($this->kind, 'expiring') => (new MailMessage)
                ->subject("Your TaleemERP subscription ends on {$this->date}")
                ->line("The subscription for {$name} ends on {$this->date}. Renew now to keep using every feature without interruption.")
                ->action('Renew subscription', $url),
            $this->kind === 'expired' => (new MailMessage)
                ->subject('Subscription ended — your institution is read-only')
                ->line("The subscription for {$name} has ended. For the next few days you can still sign in and view all your data, but changes are paused.")
                ->line("Renew before {$this->date} to avoid access being locked. Your data is safe and will not be deleted.")
                ->action('Renew subscription', $url),
            default => (new MailMessage)
                ->subject('TaleemERP access paused')
                ->line("Access for {$name} is paused because the subscription was not renewed. All your data is preserved.")
                ->action('Renew to restore access', $url),
        };
    }
}
