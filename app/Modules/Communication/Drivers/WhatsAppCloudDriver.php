<?php

namespace App\Modules\Communication\Drivers;

/**
 * Placeholder for the official WhatsApp Business Cloud API. The interface is in
 * place so it can be switched on later; until then WhatsApp messages are sent by
 * the user through wa.me links ("click to send"), which never pretends to deliver.
 */
class WhatsAppCloudDriver implements MessageDriver
{
    public const ACTIVE = false;

    public function __construct(private array $config) {}

    public function send(string $to, string $body): SendResult
    {
        return SendResult::fail('The WhatsApp Business API is not activated yet. Use “Open in WhatsApp” instead.');
    }

    public function test(): string
    {
        return 'The WhatsApp Business API is not activated yet.';
    }

    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array
    {
        return null;
    }
}
