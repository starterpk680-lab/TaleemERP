<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the institution owner: their payment was approved or rejected. */
class PaymentReviewed extends Notification implements ShouldQueue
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
        $mail = (new MailMessage)->subject($p->status === SubscriptionPayment::APPROVED ? 'Payment approved — subscription renewed' : 'Payment could not be verified');

        if ($p->status === SubscriptionPayment::APPROVED) {
            $mail->line('Your payment of Rs '.number_format((float) $p->amount).' (ref '.$p->transaction_ref.') has been verified.')
                ->line('Your subscription now runs until '.$p->institution->fresh()->subscription_ends_at?->timezone(config('taleem.timezone'))->format('d M Y').'.');
        } else {
            $mail->line('We could not verify your payment (ref '.$p->transaction_ref.').')
                ->line('Note from our team: '.$p->verification_notes);
        }

        return $mail->action('Open billing', route('tenant.billing', ['institution' => $p->institution->slug]));
    }
}
