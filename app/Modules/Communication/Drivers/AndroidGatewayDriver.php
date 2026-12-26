<?php

namespace App\Modules\Communication\Drivers;

use Illuminate\Support\Facades\Http;

/**
 * "SMS Gateway for Android" (open-source app, https://sms-gate.app): the school's own
 * Android phone and SIM send the SMS. Works through the app's Cloud server
 * (api.sms-gate.app) or a private server; the phone's local-only mode is not
 * reachable from hosting.
 *
 * config: base_url, username, password, sim_number (optional), signing_key (webhook HMAC)
 */
class AndroidGatewayDriver implements MessageDriver
{
    public const CLOUD = 'https://api.sms-gate.app/3rdparty/v1';

    public const EVENTS = ['sms:sent', 'sms:delivered', 'sms:failed'];

    public function __construct(private array $config) {}

    private function base(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? '') ?: self::CLOUD, '/');
    }

    private function http()
    {
        return Http::timeout(20)->connectTimeout(8)->acceptJson()->withBasicAuth((string) ($this->config['username'] ?? ''), (string) ($this->config['password'] ?? ''));
    }

    public function send(string $to, string $body): SendResult
    {
        if (blank($this->config['username'] ?? null) || blank($this->config['password'] ?? null)) {
            return SendResult::fail('Username and password from the app are not set.');
        }
        $payload = ['textMessage' => ['text' => $body], 'phoneNumbers' => [$to], 'withDeliveryReport' => true];
        if ($sim = (int) ($this->config['sim_number'] ?? 0)) {
            $payload['simNumber'] = $sim;
        }
        try {
            $res = $this->http()->asJson()->post($this->base().'/messages', $payload);
        } catch (\Throwable $e) {
            return SendResult::fail('Could not reach the SMS gateway server: '.class_basename($e), true);
        }
        if ($res->status() === 401) {
            return SendResult::fail('The gateway rejected the username or password.');
        }
        if (! $res->successful()) {
            return SendResult::fail("Gateway replied HTTP {$res->status()}: ".mb_substr((string) ($res->json('message') ?? $res->body()), 0, 150), $res->serverError());
        }
        $state = strtolower((string) $res->json('state'));
        if ($state === 'failed') {
            return SendResult::fail('The phone could not send the SMS.');
        }

        return SendResult::ok($res->json('id') ? (string) $res->json('id') : null);
    }

    public function test(): string
    {
        try {
            $res = $this->http()->get($this->base().'/devices');
        } catch (\Throwable $e) {
            return 'Could not reach the gateway server ('.class_basename($e).').';
        }
        if ($res->status() === 401) {
            return 'The username or password was rejected.';
        }
        if (! $res->successful()) {
            return "The gateway server replied HTTP {$res->status()}.";
        }
        $devices = is_array($res->json()) ? count($res->json()) : 0;

        return $devices ? "Connected. {$devices} ".str('phone')->plural($devices).' registered.' : 'Connected, but no phone is registered yet. Open the app and enable the Cloud server.';
    }

    /** Ask the gateway to send delivery reports to our webhook URL. */
    public function registerWebhooks(string $url): string
    {
        $ok = 0;
        foreach (self::EVENTS as $event) {
            try {
                $res = $this->http()->asJson()->post($this->base().'/webhooks', ['id' => 'taleemerp-'.str_replace(':', '-', $event), 'url' => $url, 'event' => $event]);
                $ok += $res->successful() ? 1 : 0;
            } catch (\Throwable) {
                // reported below
            }
        }

        return $ok === count(self::EVENTS) ? 'Delivery reports registered.' : "Only {$ok} of ".count(self::EVENTS).' delivery report hooks were registered. Check the username and password.';
    }

    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array
    {
        $key = (string) ($this->config['signing_key'] ?? '');
        if ($key !== '') {
            $sig = (string) ($headers['x-signature'][0] ?? '');
            $ts = (string) ($headers['x-timestamp'][0] ?? '');
            if ($sig === '' || ! ctype_digit($ts) || abs(time() - (int) $ts) > 600 || ! hash_equals(hash_hmac('sha256', $rawBody.$ts, $key), strtolower($sig))) {
                return null;
            }
        }
        $event = (string) ($payload['event'] ?? '');
        $id = $payload['payload']['messageId'] ?? null;
        if (! $id || ! in_array($event, self::EVENTS, true)) {
            return null;
        }

        return [(string) $id, substr($event, 4), $event === 'sms:failed' ? 'Phone reported: '.mb_substr((string) ($payload['payload']['reason'] ?? 'failed'), 0, 150) : null];
    }
}
