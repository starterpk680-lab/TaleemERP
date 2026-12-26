<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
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
        return app(EmailTemplates::class)->channels('payment_submitted');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payment;

        return app(EmailTemplates::class)->make('payment_submitted', self::content(
            $p->institution->name, (float) $p->amount, SubscriptionPayment::METHODS[$p->method] ?? (string) $p->method, (string) $p->transaction_ref, route('admin.payments.show', $p),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $school, float $amount, string $method, string $ref, string $url): array
    {
        return [
            'subject' => 'Payment to verify: '.$school,
            'preheader' => 'Rs '.number_format($amount)." via {$method}.",
            'heading' => 'A payment is waiting for you',
            'lines' => ["**{$school}** has submitted a subscription payment."],
            'facts' => ['Amount' => 'Rs '.number_format($amount), 'Method' => $method, 'Reference' => $ref],
            'button' => ['Review payment', $url],
        ];
    }
}
