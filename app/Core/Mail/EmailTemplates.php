<?php

namespace App\Core\Mail;

use App\Core\Appearance\AppearanceService;
use App\Core\Branding\Branding;
use App\Core\Settings\PlatformSettings;
use App\Notifications\ApplicationApproved;
use App\Notifications\ApplicationReceived;
use App\Notifications\ApplicationRejected;
use App\Notifications\BackupCopy;
use App\Notifications\ContactMessageReceived;
use App\Notifications\LoginAlert;
use App\Notifications\NewApplicationAlert;
use App\Notifications\PaymentReviewed;
use App\Notifications\PaymentSubmitted;
use App\Notifications\SecurityAlert;
use App\Notifications\SubscriptionNotice;
use Illuminate\Notifications\Messages\MailMessage;
use Throwable;

/**
 * Every email the platform sends, in one branded design (resources/views/emails/branded*.blade.php).
 *
 * Super Admin → Emails lists them with an on/off switch, a preview and a test send.
 * Password reset and email verification cannot be switched off: people would be locked out.
 *
 * A notification builds its message with make($key, $content); the same content shape is used
 * for previews (sample()), so a preview always looks exactly like the real email.
 *
 * Content keys: subject, preheader (inbox preview line), heading, greeting, lines (paragraphs;
 * **bold** allowed), facts (label → value rows), button [label, url], after (paragraphs after
 * the button), note (small grey text), audience: school | team.
 */
class EmailTemplates
{
    /** @var array<string, array{name: string, audience: string, about: string, required?: bool}> */
    public const TEMPLATES = [
        'application_received' => ['name' => 'Application received', 'audience' => 'school', 'about' => 'Sent to a school right after it registers on the website.'],
        'welcome' => ['name' => 'Welcome — account ready', 'audience' => 'school', 'about' => 'Sent when you approve a school: link to set the password and the school’s sign-in address.'],
        'application_rejected' => ['name' => 'Application not approved', 'audience' => 'school', 'about' => 'Sent when you reject an application, with your reason.'],
        'password_reset' => ['name' => 'Password reset', 'audience' => 'school', 'about' => 'Sent when someone asks for a new password. Always on.', 'required' => true],
        'verify_email' => ['name' => 'Confirm email address', 'audience' => 'school', 'about' => 'On: school owners must confirm their email before using the site (same as Settings → Security). Accounts a school creates never need it. Off: nobody confirms.'],
        'payment_approved' => ['name' => 'Payment approved', 'audience' => 'school', 'about' => 'Sent to the school owner when you approve a subscription payment.'],
        'payment_rejected' => ['name' => 'Payment not verified', 'audience' => 'school', 'about' => 'Sent to the school owner when a payment could not be verified.'],
        'subscription_ending' => ['name' => 'Subscription ending soon', 'audience' => 'school', 'about' => 'Reminder before the subscription end date.'],
        'subscription_ended' => ['name' => 'Subscription ended (read-only)', 'audience' => 'school', 'about' => 'Sent when the subscription ends and the school becomes read-only.'],
        'subscription_paused' => ['name' => 'Access paused', 'audience' => 'school', 'about' => 'Sent when the grace period is over and access is paused.'],
        'new_application_alert' => ['name' => 'New application (to you)', 'audience' => 'team', 'about' => 'Tells super admins a school has registered.'],
        'payment_submitted' => ['name' => 'Payment to verify (to you)', 'audience' => 'team', 'about' => 'Tells super admins a school submitted a payment.'],
        'contact_message' => ['name' => 'Website message (to you)', 'audience' => 'team', 'about' => 'Tells super admins someone used the contact form.'],
        'login_alert' => ['name' => 'Wrong password alert (to the person)', 'audience' => 'school', 'about' => 'After 3 wrong passwords (“Was this you?”) and when the account is locked after 5. Only for accounts with an email.'],
        'security_alert' => ['name' => 'Security alert (to you)', 'audience' => 'team', 'about' => 'After 3 wrong passwords and when an account is locked, with what the tries look like. Sent to Settings → Security → Alert email.'],
        'backup_copy' => ['name' => 'Nightly backup copy (to you)', 'audience' => 'team', 'about' => 'The encrypted nightly backup, sent to the address set on System status → Off-server copy. Switched on and off there.', 'required' => true],
    ];

    /** Illustration per email (public/images/email/<name>.png). */
    public const ART = [
        'application_received' => 'mail-check', 'welcome' => 'mail-check', 'application_rejected' => 'mail-info',
        'password_reset' => 'lock', 'verify_email' => 'mail-check',
        'payment_approved' => 'receipt-check', 'payment_rejected' => 'receipt-alert',
        'subscription_ending' => 'calendar-alert', 'subscription_ended' => 'calendar-alert', 'subscription_paused' => 'calendar-pause',
        'new_application_alert' => 'bell', 'payment_submitted' => 'receipt-check', 'contact_message' => 'bell', 'backup_copy' => 'lock', 'login_alert' => 'lock', 'security_alert' => 'bell',
    ];

    /** "Confirm email address" is the same switch as Settings → Security → Require email verification. */
    private const VERIFY_SETTING = 'auth.require_email_verification';

    public function __construct(private PlatformSettings $settings) {}

    public function enabled(string $key): bool
    {
        if (self::TEMPLATES[$key]['required'] ?? false) {
            return true;
        }

        if ($key === 'verify_email') {
            return (bool) $this->settings->get(self::VERIFY_SETTING);
        }

        return (bool) $this->settings->get("emails.{$key}", true);
    }

    public function setEnabled(string $key, bool $on): void
    {
        abort_unless(isset(self::TEMPLATES[$key]), 404);
        abort_if((self::TEMPLATES[$key]['required'] ?? false) && ! $on, 422, 'This email cannot be switched off.');
        $this->settings->set($key === 'verify_email' ? self::VERIFY_SETTING : "emails.{$key}", $on);
    }

    /** Channels for a notification of this kind: none when switched off. @return list<string> */
    public function channels(string $key): array
    {
        return $this->enabled($key) ? ['mail'] : [];
    }

    /** @param array<string, mixed> $content */
    public function make(string $key, array $content): MailMessage
    {
        $content['audience'] ??= self::TEMPLATES[$key]['audience'] ?? 'school';
        $content['art'] ??= self::ART[$key] ?? null;
        $data = $this->viewData($content);
        $mail = (new MailMessage)->subject($content['subject'])->view(['emails.branded', 'emails.branded-text'], $data);
        $support = $this->brand()['support'];
        if ($content['audience'] === 'school' && $support) {
            $mail->replyTo($support, config('app.name').' Support');
        }

        return $mail;
    }

    /** The HTML of an email, as the recipient sees it. @param array<string, mixed> $content */
    public function html(string $key, array $content): string
    {
        $content['audience'] ??= self::TEMPLATES[$key]['audience'] ?? 'school';
        $content['art'] ??= self::ART[$key] ?? null;

        return view('emails.branded', $this->viewData($content))->render();
    }

    /** @param array<string, mixed> $content @return array<string, mixed> */
    private function viewData(array $content): array
    {
        $md = fn (string $s) => preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', e($s));

        return [
            'brand' => $this->brand(),
            'subject' => $content['subject'],
            'preheader' => $content['preheader'] ?? '',
            'heading' => $content['heading'] ?? null,
            'subtitle' => $content['subtitle'] ?? null,
            'section' => $content['section'] ?? null,
            'art' => $content['art'] ?? null,
            'greeting' => $content['greeting'] ?? null,
            'lines' => array_map($md, $content['lines'] ?? []),
            'facts' => $content['facts'] ?? [],
            'button' => $content['button'] ?? null,
            'after' => array_map($md, $content['after'] ?? []),
            'note' => $content['note'] ?? null,
            'audience' => $content['audience'],
            // Plain-text version: the same words without markup.
            'text' => [
                'lines' => array_map(fn ($l) => str_replace('**', '', $l), $content['lines'] ?? []),
                'after' => array_map(fn ($l) => str_replace('**', '', $l), $content['after'] ?? []),
            ],
        ];
    }

    /** Name, colours, logo (PNG/JPG only — Gmail and Outlook do not show SVG) and contact details. @return array<string, mixed> */
    public function brand(): array
    {
        $primary = '#0b7a5c';
        $logo = null;
        try {
            $primary = (string) (app(AppearanceService::class)->tokens()['light']['primary'] ?? $primary);
        } catch (Throwable) {
        }
        try {
            $logo = app(Branding::class)->emailLogo();
        } catch (Throwable) {
        }
        if (! preg_match('/^#[0-9a-f]{6}$/i', $primary)) {
            $primary = '#0b7a5c';
        }
        $url = rtrim((string) config('app.url'), '/');

        return [
            'name' => (string) config('app.name', 'TaleemERP'),
            'url' => $url,
            'host' => (string) parse_url($url, PHP_URL_HOST),
            'primary' => $primary,
            'on_primary' => self::readableOn($primary),
            'logo' => $logo,
            'icon' => $url.'/apple-touch-icon.png',
            'tagline' => (string) config('taleem.email_tagline', ''),
            'support' => config('taleem.contact.email') ?: null,
            'whatsapp' => ($w = preg_replace('/\D/', '', (string) config('taleem.contact.whatsapp'))) ? (str_starts_with($w, '0') ? '92'.substr($w, 1) : $w) : null,
            // Only links that are set in .env (SOCIAL_*); none are invented.
            'social' => collect(['Facebook' => 'facebook', 'Instagram' => 'instagram', 'LinkedIn' => 'linkedin', 'YouTube' => 'youtube'])
                ->map(fn ($k) => config("taleem.social.{$k}"))->filter()->all(),
            'phone' => config('taleem.contact.phone') ?: null,
            'address' => config('taleem.contact.address') ?: null,
        ];
    }

    /** White or near-black text, whichever reads better on the colour. */
    public static function readableOn(string $hex): string
    {
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $l = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);

        return $l > 0.4 ? '#111827' : '#ffffff';
    }

    /**
     * Example content for the preview and the test send (clearly sample values).
     *
     * @return array<string, mixed>
     */
    public function sample(string $key): array
    {
        $school = 'Al-Noor Public School';
        $url = rtrim((string) config('app.url'), '/');
        $date = now()->addDays(7)->format('d M Y');

        return match ($key) {
            'application_received' => ApplicationReceived::content('Ahmed Raza', $school, '0300 1234567', 'TE-2412'),
            'welcome' => ApplicationApproved::content($school, 14, $url.'/set-password/sample', $url.'/app/al-noor/login'),
            'application_rejected' => ApplicationRejected::content('Ahmed Raza', $school, 'We could not reach you on the phone number given.'),
            'password_reset' => self::passwordReset('Ahmed Raza', $url.'/reset-password/sample', 60),
            'verify_email' => self::verifyEmail('Ahmed Raza', $url.'/email/verify/sample', 60),
            'payment_approved' => PaymentReviewed::content(true, $school, 12000, 'TX-889201', $date, null, $url.'/app/al-noor/billing'),
            'payment_rejected' => PaymentReviewed::content(false, $school, 12000, 'TX-889201', null, 'The transaction ID did not match our bank statement.', $url.'/app/al-noor/billing'),
            'subscription_ending' => SubscriptionNotice::content('expiring_7', $school, $date, $url.'/app/al-noor/billing'),
            'subscription_ended' => SubscriptionNotice::content('expired', $school, $date, $url.'/app/al-noor/billing'),
            'subscription_paused' => SubscriptionNotice::content('locked', $school, $date, $url.'/app/al-noor/billing'),
            'new_application_alert' => NewApplicationAlert::content($school, 'Lahore', 'Ahmed Raza', '0300 1234567', 'ahmed@example.com', $url.'/admin/applications/1'),
            'payment_submitted' => PaymentSubmitted::content($school, 12000, 'Bank transfer', 'TX-889201', $url.'/admin/payments/1'),
            'contact_message' => ContactMessageReceived::content('Sara Khan', 'City Grammar School', '0321 7654321', 'sara@example.com', 'Assalam-o-Alaikum, we have 600 students and would like a demo next week.', $url.'/admin/cms/messages'),
            'login_alert' => LoginAlert::content('warning', 'Ahmed Raza', $school, 'Chrome on Windows', '39.45.12.8', now()->timezone('Asia/Karachi')->format('d M Y, h:i a'), $url.'/forgot-password'),
            'security_alert' => SecurityAlert::content('locked', 'Ahmed Raza', 'ahmed@example.com', $school, 'Principal', '5 tries in 9 seconds: faster than a person types. Possibly an automated tool.', [now()->timezone('Asia/Karachi')->format('d M, h:i:s a').' · Script or tool · 185.220.101.4 · website'], $url.'/admin/security'),
            'backup_copy' => BackupCopy::content('taleemerp-sample-20261218-210000.sql.gz', 58163, true, now()->format('d M Y, h:i a'), $url.'/admin/system#backups'),
            default => abort(404),
        };
    }

    /** @return array<string, mixed> */
    public static function passwordReset(?string $name, string $url, int $minutes): array
    {
        return [
            'subject' => 'Reset your '.config('app.name').' password',
            'preheader' => "This link works for {$minutes} minutes.",
            'heading' => 'Reset your password',
            'subtitle' => 'No worries — it only takes a minute.',
            'greeting' => $name ? "Assalam-o-Alaikum {$name}," : 'Assalam-o-Alaikum,',
            'lines' => ['We received a request to reset the password for your account. Click the button below to choose a new one.'],
            'button' => ['Choose a new password', $url],
            'after' => ["This link works for {$minutes} minutes and can be used once."],
            'note' => 'If you did not ask for this, you can ignore this email — your password stays the same.',
        ];
    }

    /** @return array<string, mixed> */
    public static function verifyEmail(?string $name, string $url, int $minutes): array
    {
        return [
            'subject' => 'Confirm your email address',
            'preheader' => 'One click to confirm it is you.',
            'heading' => 'Confirm your email address',
            'subtitle' => 'One click and you are all set.',
            'greeting' => $name ? "Assalam-o-Alaikum {$name}," : 'Assalam-o-Alaikum,',
            'lines' => ['Please confirm this email address so we can send you important messages about your account.'],
            'button' => ['Confirm my email', $url],
            'after' => ["The link works for {$minutes} minutes."],
            'note' => 'If you did not create an account, you can ignore this email.',
        ];
    }

    /**
     * SPF / DKIM / DMARC for the sending domain: these decide whether mail lands in the inbox.
     *
     * @return array{domain: ?string, checks: list<array{name: string, ok: bool, found: ?string, fix: string}>}
     */
    public function deliverability(): array
    {
        $from = (string) config('mail.from.address');
        $domain = str_contains($from, '@') ? strtolower(substr(strrchr($from, '@'), 1)) : null;
        if (! $domain) {
            return ['domain' => null, 'checks' => []];
        }
        $txt = fn (string $host) => collect(@dns_get_record($host, DNS_TXT) ?: [])->pluck('txt')->map(fn ($t) => (string) $t);
        $spf = $txt($domain)->first(fn ($t) => str_starts_with(strtolower($t), 'v=spf1'));
        $dmarc = $txt("_dmarc.{$domain}")->first(fn ($t) => str_starts_with(strtolower($t), 'v=dmarc1'));
        $dkim = collect(['hostingermail-a', 'hostingermail-b', 'hostingermail-c'])
            ->filter(fn ($s) => (@dns_get_record("{$s}._domainkey.{$domain}", DNS_CNAME) ?: @dns_get_record("{$s}._domainkey.{$domain}", DNS_TXT)) ?: false)->values();
        $host = strtolower((string) config('mail.mailers.smtp.host'));
        $hostinger = str_contains($host, 'hostinger');

        return ['domain' => $domain, 'checks' => [
            [
                'name' => 'SPF (who may send for '.$domain.')',
                'ok' => $spf !== null && (! $hostinger || str_contains($spf, '_spf.mail.hostinger.com')),
                'found' => $spf,
                'fix' => $spf === null
                    ? 'Add a TXT record at @: v=spf1 include:_spf.mail.hostinger.com ~all'
                    : 'Change the SPF TXT record at @ to include Hostinger: v=spf1 include:_spf.mail.hostinger.com ~all (keep only one SPF record).',
            ],
            [
                'name' => 'DKIM (signature)',
                'ok' => ! $hostinger || $dkim->isNotEmpty(),
                'found' => $dkim->isNotEmpty() ? $dkim->implode(', ') : null,
                'fix' => 'In hPanel → Emails → '.$domain.' → DNS settings, press “Set as default” for DKIM (CNAME records hostingermail-a/b/c._domainkey).',
            ],
            [
                'name' => 'DMARC (policy)',
                'ok' => $dmarc !== null,
                'found' => $dmarc,
                'fix' => 'Add a TXT record at _dmarc: v=DMARC1; p=quarantine; rua=mailto:'.(config('taleem.contact.email') ?: 'you@'.$domain),
            ],
        ]];
    }
}
