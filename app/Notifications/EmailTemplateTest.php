<?php

namespace App\Notifications;

use App\Core\Mail\EmailTemplates;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Super Admin → Emails → "Send test to me": the real design with sample values, marked [Test]. */
class EmailTemplateTest extends Notification
{
    public function __construct(public string $key) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = app(EmailTemplates::class);
        $content = $t->sample($this->key);
        $content['subject'] = '[Test] '.$content['subject'];

        return $t->make($this->key, $content);
    }
}
