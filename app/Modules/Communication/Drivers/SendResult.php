<?php

namespace App\Modules\Communication\Drivers;

final class SendResult
{
    public function __construct(
        public bool $ok,
        public ?string $providerMessageId = null,
        public ?string $error = null,
        public bool $retryable = false,
        /** Plain words for the person who pressed "Test" (instead of the generic "accepted"). */
        public ?string $note = null,
    ) {}

    public static function ok(?string $id = null, ?string $note = null): self
    {
        return new self(true, $id, null, false, $note);
    }

    public static function fail(string $error, bool $retryable = false): self
    {
        return new self(false, null, mb_substr($error, 0, 250), $retryable);
    }
}
