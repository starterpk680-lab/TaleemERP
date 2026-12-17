<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use App\Core\Phone\PhoneNumber;
use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Sent to Super Admins when someone uses the website contact form. */
class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ContactMessage $message) {}

    public function via(object $notifiable): array
    {
        return app(EmailTemplates::class)->channels('contact_message');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = $this->message;
        $mail = app(EmailTemplates::class)->make('contact_message', self::content(
            (string) $m->name, $m->institution, PhoneNumber::display($m->phone), $m->email, (string) $m->message, route('admin.cms.messages.index'),
        ));

        return $m->email ? $mail->replyTo($m->email, $m->name) : $mail;
    }

    /** @return array<string, mixed> */
    public static function content(string $name, ?string $institution, ?string $phone, ?string $email, string $message, string $url): array
    {
        return [
            'subject' => 'Website message from '.$name,
            'preheader' => Str::limit($message, 90),
            'heading' => 'New message from the website',
            'facts' => array_filter(['From' => $name, 'School' => $institution, 'Phone' => $phone, 'Email' => $email]),
            'lines' => [Str::limit($message, 800)],
            'button' => ['Open messages', $url],
            'note' => $email ? 'Reply to this email to answer '.$name.' directly.' : null,
        ];
    }
}
