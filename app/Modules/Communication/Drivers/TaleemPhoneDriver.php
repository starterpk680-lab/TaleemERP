<?php

namespace App\Modules\Communication\Drivers;

use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsExpiry;
use App\Modules\Communication\SmsPace;
use App\Modules\Communication\SmsPhoneWaker;

/**
 * The school's own phone (TaleemERP SMS app). Messages stay "queued" and the phone
 * collects them, sends them from its SIM and reports back. A phone in battery-saver
 * mode sleeps and is woken by a silent push when something is queued (SmsPhoneWaker).
 * A test only queues one message.
 */
class TaleemPhoneDriver implements MessageDriver
{
    public function __construct(private MessageProvider $provider) {}

    public function send(string $to, string $body): SendResult
    {
        $m = new Message(['to' => $to, 'body' => $body]);
        $m->forceFill(['institution_id' => $this->provider->institution_id, 'provider_id' => $this->provider->id, 'channel' => 'sms', 'recipient_type' => 'custom', 'segments' => MessagingService::segments($body), 'status' => 'queued', 'expires_at' => SmsExpiry::at('test', $this->provider)])->save();

        if ($at = $this->provider->quietUntil()) {
            return SendResult::ok('queued-'.$m->id, 'Test SMS queued. It is outside the school\'s sending hours, so the phone sends it at '.$at->setTimezone(config('taleem.timezone', 'Asia/Karachi'))->format('g:i A').'.');
        }
        // A test: the wake-up goes now (not after the page loads), so we can tell whether the SMS
        // travelled inside it. That works even when the phone has not checked in for days.
        app(SmsPhoneWaker::class)->wake($this->provider->id, now: true, force: true);
        $m->refresh();
        if ($m->status === 'sending' && $m->sms_phone_id) {
            $name = SmsPhone::query()->whereKey($m->sms_phone_id)->value('name');

            return SendResult::ok('pushed-'.$m->id, 'Test SMS sent to '.($name ?: 'the phone').' inside the wake-up (Google accepted it). The phone sends it from its SIM within seconds; check the phone you sent it to. Its report shows here once the phone has internet.');
        }

        if ($slow = SmsPace::text($this->provider)) {
            return SendResult::ok('queued-'.$m->id, 'Test SMS queued behind the others. '.$slow.'.');
        }

        return $this->onlinePhones() ? SendResult::ok('queued-'.$m->id) : SendResult::fail('Queued, but no phone is connected right now. It is sent as soon as the phone checks in. Open the TaleemERP SMS app and check it says "Ready"; if it stops when the screen is off, follow "Keep sending with the screen off" in the app.', true);
    }

    public function test(): string
    {
        $phones = SmsPhone::query()->where('provider_id', $this->provider->id)->get();
        if ($phones->isEmpty()) {
            return 'No phone is connected yet. Click "Connect a phone" and enter the code in the app.';
        }
        $on = $phones->filter->online();
        if ($on->isNotEmpty()) {
            return 'Connected: '.$on->pluck('name')->implode(', ').'.';
        }
        $asleep = $phones->filter->sleeping();
        if ($asleep->isNotEmpty()) {
            $woken = app(SmsPhoneWaker::class)->wake($this->provider->id, now: true);

            return 'Asleep to save battery: '.$asleep->pluck('name')->implode(', ').'. '.($woken ? 'A wake-up was sent; it wakes up when there is SMS to send.' : 'It wakes up when there is SMS to send.');
        }

        return 'Phone not seen for a while. Check it is switched on, has internet and the TaleemERP SMS app says "Ready". If it stops when the screen is off, open the app and follow "Keep sending with the screen off" (TECNO, Infinix, Xiaomi and others stop apps to save battery).';
    }

    /** The phone reports results through its own app connection, never a webhook. */
    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array
    {
        return null;
    }

    private function onlinePhones(): int
    {
        return SmsPhone::query()->where('provider_id', $this->provider->id)->where('paused', false)->get()->filter->reachable()->count();
    }
}
