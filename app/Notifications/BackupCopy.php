<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The nightly off-server backup copy (System status → Off-server copy).
 * Sent right away (not queued) because the zip is deleted after sending.
 * The zip password is never put in this email.
 */
class BackupCopy extends Notification
{
    /** @param string|null $zip Path of the encrypted zip; null when the backup is too large to email. */
    public function __construct(public string $file, public int $bytes, public ?string $zip) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = app(EmailTemplates::class)->make('backup_copy', self::content($this->file, $this->bytes, $this->zip !== null, now()->timezone('Asia/Karachi')->format('d M Y, h:i a'), url('/admin/system#backups')));
        if ($this->zip !== null) {
            // The bytes, not the path: the zip is deleted as soon as sending finishes.
            $mail->attachData((string) file_get_contents($this->zip), basename($this->zip), ['mime' => 'application/zip']);
        }

        return $mail;
    }

    /** @return array<string, mixed> */
    public static function content(string $file, int $bytes, bool $attached, string $when, string $url): array
    {
        $size = $bytes > 1048576 ? number_format($bytes / 1048576, 1).' MB' : number_format($bytes / 1024, 1).' KB';

        return $attached ? [
            'subject' => 'Backup copy — '.$when,
            'preheader' => 'Tonight’s encrypted database backup is attached.',
            'heading' => 'Your nightly backup copy',
            'lines' => [
                'The encrypted database backup is attached. Keep this email: it is your copy outside the server.',
                'To open it, use **7-Zip** or **WinRAR** and the backup password you chose on System status. The password is not in this email.',
            ],
            'facts' => ['File' => preg_replace('/\.sql\.gz$/', '.zip', $file), 'Size' => $size, 'Made' => $when],
            'note' => 'Without the backup password this file cannot be opened. If you have lost it, set a new one on System status; later copies will use the new password.',
            'button' => ['Open System status', $url],
        ] : [
            'subject' => 'Backup too large to email — '.$when,
            'preheader' => 'Please download tonight’s backup from System status.',
            'heading' => 'Backup too large to email',
            'lines' => ['Tonight’s backup was made, but at **'.$size.'** it is too large to send by email.', 'Please download it from System status and keep it on your computer or Google Drive.'],
            'facts' => ['File' => $file, 'Made' => $when],
            'button' => ['Download from System status', $url],
        ];
    }
}
