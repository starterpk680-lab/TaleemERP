<?php

namespace App\Modules\Communication\Drivers;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * Generic HTTP SMS gateway (most Pakistani bulk-SMS providers: an HTTPS URL
 * with the number, message, sender ID and an API key as GET or POST fields).
 *
 * config: url, method (GET|POST), body_format (form|json), params ("key=value" per line,
 *         placeholders {to} {message} {sender}), headers ("Name: value" per line), sender,
 *         phone_format (plus|intl|local), success_contains, id_path, status_field, id_field
 */
class HttpSmsDriver implements MessageDriver
{
    public function __construct(private array $config) {}

    public static function formatPhone(string $e164, string $format): string
    {
        $nsn = substr($e164, 3); // 3XXXXXXXXX

        return match ($format) {
            'intl' => '92'.$nsn,
            'local' => '0'.$nsn,
            default => $e164,
        };
    }

    /** @return array<string, string> */
    public static function lines(?string $text, string $sep): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            if (! str_contains($line, $sep)) {
                continue;
            }
            [$k, $v] = array_map('trim', explode($sep, $line, 2));
            if ($k !== '') {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    public function send(string $to, string $body): SendResult
    {
        $url = (string) ($this->config['url'] ?? '');
        if (! preg_match('#^https?://#i', $url)) {
            return SendResult::fail('The gateway URL is not set.');
        }
        $vars = ['{to}' => self::formatPhone($to, $this->config['phone_format'] ?? 'plus'), '{message}' => $body, '{sender}' => (string) ($this->config['sender'] ?? '')];
        $params = array_map(fn ($v) => strtr($v, $vars), self::lines($this->config['params'] ?? '', '='));
        $headers = self::lines($this->config['headers'] ?? '', ':');

        try {
            $req = Http::timeout(20)->connectTimeout(8)->withHeaders($headers)->acceptJson();
            $method = strtoupper($this->config['method'] ?? 'GET');
            $res = match (true) {
                $method === 'GET' => $req->get($url, $params),
                ($this->config['body_format'] ?? 'form') === 'json' => $req->asJson()->post($url, $params),
                default => $req->asForm()->post($url, $params),
            };
        } catch (\Throwable $e) {
            return SendResult::fail('Could not reach the gateway: '.class_basename($e), true);
        }

        $text = (string) $res->body();
        if (! $res->successful()) {
            return SendResult::fail("Gateway replied HTTP {$res->status()}: ".mb_substr(strip_tags($text), 0, 150), $res->serverError());
        }
        $needle = trim((string) ($this->config['success_contains'] ?? ''));
        if ($needle !== '' && ! str_contains(strtolower($text), strtolower($needle))) {
            return SendResult::fail('Gateway did not confirm: '.mb_substr(strip_tags($text), 0, 150));
        }
        $id = null;
        if ($path = trim((string) ($this->config['id_path'] ?? ''))) {
            $json = $res->json();
            $id = is_array($json) ? Arr::get($json, $path) : null;
        }

        return SendResult::ok($id !== null ? (string) $id : null);
    }

    public function test(): string
    {
        return 'This gateway can only be checked by sending a real SMS. Use “Send test SMS”.';
    }

    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array
    {
        $idField = trim((string) ($this->config['id_field'] ?? '')) ?: null;
        $statusField = trim((string) ($this->config['status_field'] ?? '')) ?: null;
        $id = $idField ? Arr::get($payload, $idField) : ($payload['message_id'] ?? $payload['messageId'] ?? $payload['msgid'] ?? $payload['id'] ?? null);
        $raw = strtolower((string) ($statusField ? Arr::get($payload, $statusField) : ($payload['status'] ?? $payload['state'] ?? $payload['dlr'] ?? '')));
        if (! $id || $raw === '') {
            return null;
        }
        $status = match (true) {
            in_array($raw, ['delivered', 'delivrd', 'success', 'deliver', '1'], true) => 'delivered',
            in_array($raw, ['failed', 'undelivered', 'undeliv', 'rejected', 'rejectd', 'expired', 'error', '2', '16'], true) => 'failed',
            in_array($raw, ['sent', 'submitted', 'accepted', 'enroute', '8'], true) => 'sent',
            default => null,
        };

        return $status ? [(string) $id, $status, $status === 'failed' ? 'Gateway reported: '.$raw : null] : null;
    }
}
