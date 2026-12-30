<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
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

    public static function templateKey(string $kind): string
    {
        return match (true) {
            str_starts_with($kind, 'expiring') => 'subscription_ending',
            $kind === 'expired' => 'subscription_ended',
            default => 'subscription_paused',
        };
    }

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels(self::templateKey($this->kind));
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(EmailTemplates::class)->make(self::templateKey($this->kind), self::content(
            $this->kind, $this->institution->name, (string) $this->date, route('tenant.billing', ['institution' => $this->institution->slug]),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $kind, string $school, string $date, string $url): array
    {
        $app = config('app.name');

        return match (self::templateKey($kind)) {
            'subscription_ending' => [
                'subject' => "Your {$app} subscription ends on {$date}",
                'preheader' => 'Renew in a minute to keep everything running.',
                'heading' => 'Your subscription ends soon',
                'subtitle' => "It ends on {$date}.",
                'lines' => ["The subscription for **{$school}** ends on **{$date}**. Renew now so fees, attendance, results and SMS keep running without interruption."],
                'button' => ['Renew subscription', $url],
            ],
            'subscription_ended' => [
                'subject' => 'Subscription ended — your school is read-only',
                'preheader' => "Renew before {$date} to avoid a pause.",
                'heading' => 'Your subscription has ended',
                'lines' => [
                    "The subscription for **{$school}** has ended. For a few days you can still sign in and see all your data, but changes are paused.",
                    "Renew before **{$date}** to avoid access being paused. Your data is safe and will not be deleted.",
                ],
                'button' => ['Renew subscription', $url],
            ],
            default => [
                'subject' => "{$app} access paused for {$school}",
                'preheader' => 'Your data is safe. Renew to continue.',
                'heading' => 'Access is paused',
                'lines' => ["Access for **{$school}** is paused because the subscription was not renewed. All your data is kept safe.", 'Renew any time and everything is back immediately.'],
                'button' => ['Renew to restore access', $url],
            ],
        };
    }
}
