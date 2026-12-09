<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = $this->message;
        $mail = (new MailMessage)
            ->subject('Website message from '.$m->name)
            ->line(trim($m->name.($m->institution ? ' · '.$m->institution : '')))
            ->line('Phone: '.(PhoneNumber::display($m->phone) ?? '—').' · Email: '.($m->email ?? '—'))
            ->line(Str::limit($m->message, 800))
            ->action('Open inbox', route('admin.cms.messages.index'));

        return $m->email ? $mail->replyTo($m->email, $m->name) : $mail;
    }
}
