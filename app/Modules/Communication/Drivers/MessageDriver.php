<?php

namespace App\Modules\Communication\Drivers;

interface MessageDriver
{
    /** @param string $to E.164 number (+923001234567) */
    public function send(string $to, string $body): SendResult;

    /** Check the credentials without sending a message where the gateway allows it. Returns a short human-readable result. */
    public function test(): string;

    /** Map a delivery webhook to [provider message id, status (sent|delivered|failed), error]; null if not understood. */
    public function parseWebhook(array $payload, array $headers, string $rawBody): ?array;
}
