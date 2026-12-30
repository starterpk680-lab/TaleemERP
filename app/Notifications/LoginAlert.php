<?php

namespace App\Notifications;

use App\Core\Auth\AccountLock;
use App\Core\Mail\EmailTemplates;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person whose password was typed wrong: after the 3rd try ("warning") and
 * when the account is locked after the 5th ("locked"). Queued, so sending email never
 * slows the sign-in answer (and timing reveals nothing).
 */
class LoginAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $stage) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('login_alert');
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $notifiable */
        $last = collect($notifiable->failed_login_log ?? [])->last() ?? [];

        return app(EmailTemplates::class)->make('login_alert', self::content(
            $this->stage, $notifiable->name, $notifiable->institution?->name, (string) ($last['device'] ?? 'Unknown device'), (string) ($last['ip'] ?? '—'),
            now()->parse($last['at'] ?? now())->timezone('Asia/Karachi')->format('d M Y, h:i a'), url('/forgot-password'),
        ));
    }

    /** @return array<string, mixed> */
    public static function content(string $stage, ?string $name, ?string $school, string $device, string $ip, string $when, string $resetUrl): array
    {
        $facts = ['When' => $when, 'Device' => $device, 'Network (IP)' => $ip] + ($school ? ['School' => $school] : []);

        return $stage === 'locked' ? [
            'subject' => 'Your account has been locked for safety',
            'preheader' => 'Too many wrong passwords. Set a new password to unlock it.',
            'heading' => 'Your account is locked',
            'section' => 'Security alert',
            'greeting' => $name ? "Dear {$name}," : null,
            'lines' => [
                'Someone typed a wrong password for your account **'.AccountLock::LOCK_AT.' times**, so we locked it to keep it safe. Nobody can sign in now, not even with the right password.',
                'To unlock it, set a new password with the button below. If you have no email access, ask your school to reset your password.',
            ],
            'facts' => $facts,
            'button' => ['Set a new password', $resetUrl],
            'after' => ['If this was not you, someone may know your username. Choose a strong new password that you do not use anywhere else.'],
        ] : [
            'subject' => 'Wrong password typed for your account',
            'preheader' => AccountLock::WARN_AT.' wrong passwords. Was this you?',
            'heading' => 'Was this you?',
            'section' => 'Security alert',
            'greeting' => $name ? "Dear {$name}," : null,
            'lines' => [
                'A wrong password was typed for your account **'.AccountLock::WARN_AT.' times**. Your account is safe: the password was not accepted.',
                'If this was you and you forgot your password, set a new one with the button below. After '.AccountLock::LOCK_AT.' wrong tries the account is locked for safety.',
            ],
            'facts' => $facts,
            'button' => ['Set a new password', $resetUrl],
            'after' => ['If this was not you, you do not need to do anything now, but consider changing your password.'],
        ];
    }
}
