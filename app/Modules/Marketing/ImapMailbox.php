<?php

namespace App\Modules\Marketing;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;
use Webklex\PHPIMAP\Message;

/**
 * The info@ inbox over IMAP (Hostinger: imap.hostinger.com:993, SSL), with the same login as
 * sending (MAIL_USERNAME / MAIL_PASSWORD). Opened read-only ("examine") and fetched with
 * "peek", so nothing in the mailbox changes.
 */
class ImapMailbox implements MarketingMailbox
{
    private ?Client $client = null;

    private ?Folder $folder = null;

    /** @param array<string, mixed> $settings Outreach::settings() */
    public function __construct(private array $settings) {}

    public function uidValidity(): ?int
    {
        $status = $this->folder()->examine();

        return isset($status['uidvalidity']) ? (int) $status['uidvalidity'] : null;
    }

    public function fetch(int $afterUid, CarbonInterface $since): array
    {
        $messages = $this->folder()->query()->since($since->toDateTime())->leaveUnread()->setFetchFlags(false)->setFetchBody(true)->getByUidGreater($afterUid);
        $out = [];
        foreach ($messages as $m) {
            /** @var Message $m */
            $text = $m->getTextBody();
            if (trim($text) === '') {
                $text = trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div)[^>]*>#i', "\n", $m->getHTMLBody())), ENT_QUOTES | ENT_HTML5));
            }
            $from = $m->getFrom()->first();
            $refs = $m->get('references')?->toArray() ?? [];
            $out[] = [
                'uid' => (int) $m->getUid(),
                'message_id' => (string) $m->get('message_id') ?: null,
                'in_reply_to' => (string) $m->get('in_reply_to') ?: null,
                'references' => array_values(array_filter(array_map('strval', is_array($refs) ? $refs : [$refs]))),
                'from' => (string) ($from->mail ?? ''),
                'subject' => Str::limit((string) $m->getSubject(), 250),
                'text' => Str::limit(str_replace("\r\n", "\n", $text), 20000),
                'date' => optional($m->getDate()->first())?->toIso8601String(),
                'failed_recipients' => (string) ($m->getHeader()?->get('x_failed_recipients') ?? '') ?: null,
            ];
        }
        usort($out, fn ($a, $b) => $a['uid'] <=> $b['uid']);

        return $out;
    }

    private function folder(): Folder
    {
        if ($this->folder) {
            return $this->folder;
        }
        $this->client = (new ClientManager(['options' => ['fetch' => IMAP::FT_PEEK, 'fetch_flags' => false]]))->make([
            'host' => $this->settings['imap_host'],
            'port' => (int) $this->settings['imap_port'],
            'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => config('mail.mailers.smtp.username'),
            'password' => config('mail.mailers.smtp.password'),
            'protocol' => 'imap',
            'timeout' => 20,
        ]);
        $this->client->connect();

        return $this->folder = $this->client->getFolderByPath('INBOX');
    }

    public function __destruct()
    {
        try {
            $this->client?->disconnect();
        } catch (\Throwable) {
        }
    }
}
