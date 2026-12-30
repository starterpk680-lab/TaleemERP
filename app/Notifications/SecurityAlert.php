<?php

namespace App\Notifications;

use App\Core\Auth\AccountLock;
use App\Core\Mail\EmailTemplates;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the platform's security address (Settings → Security): wrong passwords and locked accounts. */
class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param bool $flood This hour's alert limit was reached; later alerts are only on the Security page. */
    public function __construct(public int $userId, public string $stage, public bool $flood = false) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('security_alert');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $user = User::withTrashed()->with('institution')->find($this->userId);
        $log = $user?->failed_login_log ?? [];
        $tries = array_map(fn ($e) => now()->parse($e['at'])->timezone('Asia/Karachi')->format('d M, h:i:s a').' · '.($e['device'] ?? '?').' · '.($e['ip'] ?? '?').' · '.($e['via'] ?? ''), array_slice($log, -AccountLock::LOCK_AT));

        return app(EmailTemplates::class)->make('security_alert', self::content(
            $this->stage, (string) ($user?->name ?? 'Deleted user'), (string) ($user?->email ?: $user?->username ?: $user?->phone ?: '—'), $user?->institution?->name, (string) ($user?->roleLabel() ?? ''),
            AccountLock::assess($log)['summary'], $tries, url('/admin/security'), $this->flood,
        ));
    }

    /**
     * @param  list<string>  $tries
     * @return array<string, mixed>
     */
    public static function content(string $stage, string $name, string $login, ?string $school, string $role, string $assessment, array $tries, string $url, bool $flood = false): array
    {
        $locked = $stage === 'locked';

        return [
            'subject' => ($locked ? 'Account locked: ' : 'Wrong passwords: ').$name.($school ? " ({$school})" : ''),
            'preheader' => $assessment,
            'heading' => $locked ? 'An account was locked' : AccountLock::WARN_AT.' wrong passwords for an account',
            'section' => 'Security alert',
            'lines' => array_values(array_filter([
                $locked
                    ? "**{$name}** typed a wrong password ".AccountLock::LOCK_AT.' times, so the account is now locked. It opens again only after a password reset.'
                    : "Someone typed a wrong password for **{$name}** ".AccountLock::WARN_AT.' times. The account locks after '.AccountLock::LOCK_AT.'.',
                "**What it looks like:** {$assessment}",
                $flood ? '**Many alerts this hour.** To keep your inbox usable, no more alert emails will be sent this hour. Every case is still listed on the Security page.' : null,
            ])),
            'facts' => array_filter(['Account' => $name, 'Login' => $login, 'School' => $school ?: 'Platform (no school)', 'Role' => $role]),
            'after' => $tries === [] ? [] : ['**Recent tries** (time · device · network · where):', ...$tries],
            'button' => ['Open Security page', $url],
            'note' => $locked ? 'On the Security page you can send the person a reset link or unlock the account.' : null,
        ];
    }
}
