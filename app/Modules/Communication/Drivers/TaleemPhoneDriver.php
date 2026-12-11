<?php

namespace App\Modules\Communication\Drivers;

use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;

/**
 * The school's own phone (TaleemERP SMS Phone app). Nothing is pushed from
 * here: messages stay "queued" and the phone collects them every few seconds,
 * sends them from its SIM and reports back. A test only queues one message.
 */
class TaleemPhoneDriver implements MessageDriver
{
    public function __construct(private MessageProvider $provider) {}

    public function send(string $to, string $body): SendResult
    {
        $m = new Message(['to' => $to, 'body' => $body]);
        $m->forceFill(['institution_id' => $this->provider->institution_id, 'provider_id' => $this->provider->id, 'channel' => 'sms', 'recipient_type' => 'custom', 'segments' => 1, 'status' => 'queued'])->save();

        return $this->onlinePhones() ? SendResult::ok('queued-'.$m->id) : SendResult::fail('Queued, but no phone is connected right now. It is sent as soon as the phone checks in. Open the TaleemERP SMS app; if it stops when the screen is off, follow "Keep sending with the screen off" in the app.', true);
    }

    public function test(): string
    {
        $phones = SmsPhone::query()->where('provider_id', $this->provider->id)->get();
        if ($phones->isEmpty()) {
            return 'No phone is connected yet. Click "Connect a phone" and enter the code in the app.';
        }
        $on = $phones->filter->online();

        return $on->isEmpty()
            ? 'Phone not seen for a while. Check it is switched on, has internet and the app is running. If this happens when the screen is off, open the app and follow "Keep sending with the screen off" (TECNO, Infinix, Xiaomi and others stop apps to save battery).'
            : 'Connected: '.$on->pluck('name')->implode(', ').'.';
    }

    /** The phone reports results through its own app connection, never a webhook. */
    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array
    {
        return null;
    }

    private function onlinePhones(): int
    {
        return SmsPhone::query()->where('provider_id', $this->provider->id)->where('paused', false)->get()->filter->online()->count();
    }
}
