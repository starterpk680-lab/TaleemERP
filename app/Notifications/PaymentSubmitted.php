<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To Super Admins: a payment is waiting for verification. */
class PaymentSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SubscriptionPayment $payment) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payment;

        return (new MailMessage)
            ->subject('Payment to verify: '.$p->institution->name)
            ->line($p->institution->name.' submitted Rs '.number_format((float) $p->amount).' via '.(SubscriptionPayment::METHODS[$p->method] ?? $p->method).' (ref '.$p->transaction_ref.').')
            ->action('Review payment', route('admin.payments.show', $p));
    }
}
