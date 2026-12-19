<?php

namespace App\Modules\Marketing;

use Carbon\CarbonInterface;

/** Read-only view of the mailbox replies arrive in (real: ImapMailbox; tests: a fake). */
interface MarketingMailbox
{
    public function uidValidity(): ?int;

    /**
     * Mail newer than $afterUid that arrived since $since, oldest first. Never marks anything read.
     *
     * @return list<array{uid: int, message_id: ?string, in_reply_to: ?string, references: list<string>, from: string, subject: string, text: string, date: ?string, failed_recipients: ?string}>
     */
    public function fetch(int $afterUid, CarbonInterface $since): array;
}
