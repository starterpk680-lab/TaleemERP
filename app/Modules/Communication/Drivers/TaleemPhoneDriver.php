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

        return $this->onlinePhones() ? SendResult::ok('queued-'.$m->id) : SendResult::fail('Queued, but no phone is connected right now. Open the TaleemERP SMS Phone app.', true);
    }

    public function test(): string
    {
        $phones = SmsPhone::query()->where('provider_id', $this->provider->id)->get();
        if ($phones->isEmpty()) {
            return 'No phone is connected yet. Click "Connect a phone" and enter the code in the app.';
        }
        $on = $phones->filter->online();

        return $on->isEmpty()
            ? 'Phone not seen for a while. Check it is switched on, has internet, and the app is running.'
            : 'Connected: '.$on->pluck('name')->implode(', ').'.';
    }

    private function onlinePhones(): int
    {
        return SmsPhone::query()->where('provider_id', $this->provider->id)->where('paused', false)->get()->filter->online()->count();
    }
}
