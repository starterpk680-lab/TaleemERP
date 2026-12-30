<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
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
        return app(EmailTemplates::class)->channels($this->payment->status === SubscriptionPayment::APPROVED ? 'payment_approved' : 'payment_rejected');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payment;
        $ok = $p->status === SubscriptionPayment::APPROVED;

        return app(EmailTemplates::class)->make($ok ? 'payment_approved' : 'payment_rejected', self::content(
            $ok, $p->institution->name, (float) $p->amount, (string) $p->transaction_ref,
            $p->institution->fresh()->subscription_ends_at?->timezone(config('taleem.timezone'))->format('d M Y'),
            $p->verification_notes, route('tenant.billing', ['institution' => $p->institution->slug]),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(bool $approved, string $school, float $amount, string $ref, ?string $until, ?string $notes, string $url): array
    {
        $rs = 'Rs '.number_format($amount);

        return $approved ? [
            'subject' => 'Payment received — subscription renewed',
            'preheader' => "{$rs} verified. Thank you!",
            'heading' => 'Thank you — payment received',
            'subtitle' => 'Your subscription has been renewed.',
            'lines' => ["We have verified your payment for **{$school}**. Your subscription has been renewed."],
            'facts' => array_filter(['Amount' => $rs, 'Reference' => $ref, 'Subscription valid until' => $until]),
            'button' => ['View billing', $url],
        ] : [
            'subject' => 'We could not verify your payment',
            'preheader' => "Payment {$ref} needs your attention.",
            'heading' => 'We could not verify your payment',
            'lines' => ["We could not verify the payment for **{$school}**. Please check the details below and submit it again, or reply to this email."],
            'facts' => array_filter(['Amount' => $rs, 'Reference' => $ref, 'Note from our team' => $notes]),
            'button' => ['Open billing', $url],
        ];
    }
}
