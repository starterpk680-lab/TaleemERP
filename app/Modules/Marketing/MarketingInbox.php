<?php

namespace App\Modules\Marketing;

use App\Core\Settings\PlatformSettings;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads replies to marketing emails from the info@ inbox (IMAP), every few minutes.
 *
 * The inbox is shared with normal mail, so this only **reads**: it never marks anything as
 * read, moves or deletes it (IMAP "peek"). It picks out only
 *  - replies to our marketing emails (their In-Reply-To / References carry our "mkt-" id), or
 *    mail from a school on the marketing list;
 *  - bounce notices for our marketing emails (the school's address does not exist).
 * Everything else in the inbox is ignored.
 */
class MarketingInbox
{
    public function __construct(private PlatformSettings $platform, private Outreach $outreach, private ?MarketingMailbox $mailbox = null) {}

    public function configured(): bool
    {
        $s = $this->outreach->settings();

        return (bool) $s['read_replies'] && filled($s['imap_host']) && filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password'));
    }

    /** @return array{at: string, ok: bool, found: int, message: string}|null */
    public function lastCheck(): ?array
    {
        $v = $this->platform->get('marketing.inbox_last');

        return is_array($v) ? $v : null;
    }

    /** @return array{at: string, ok: bool, found: int, message: string} */
    public function check(): array
    {
        if (! $this->configured()) {
            return $this->record(false, 0, 'Reading replies is off, or the email password is not set on the server.');
        }
        try {
            $mailbox = $this->mailbox ?? new ImapMailbox($this->outreach->settings());
            $state = $this->platform->get('marketing.inbox_state', []);
            $validity = $mailbox->uidValidity();
            $lastUid = is_array($state) && ($state['validity'] ?? null) === $validity ? (int) ($state['uid'] ?? 0) : 0;
            // First run (or the mailbox was rebuilt): look back 14 days.
            $mails = $mailbox->fetch($lastUid, now()->subDays($lastUid === 0 ? 14 : 3));
            $found = 0;
            $maxUid = $lastUid;
            foreach ($mails as $mail) {
                $maxUid = max($maxUid, (int) $mail['uid']);
                $found += $this->take($mail) ? 1 : 0;
            }
            $this->platform->set('marketing.inbox_state', ['validity' => $validity, 'uid' => $maxUid]);

            return $this->record(true, $found, $found ? "{$found} new repl".($found === 1 ? 'y' : 'ies').'.' : 'No new replies.');
        } catch (Throwable $e) {
            Log::warning('Marketing inbox check failed: '.$e->getMessage());

            return $this->record(false, 0, 'Could not read the inbox: '.Str::limit($e->getMessage(), 160));
        }
    }

    /**
     * One email from the inbox. Returns true when it belonged to the marketing list.
     *
     * @param  array{uid: int, message_id: ?string, in_reply_to: ?string, references: list<string>, from: string, subject: string, text: string, date: ?string, failed_recipients: ?string}  $mail
     */
    public function take(array $mail): bool
    {
        $msgId = $mail['message_id'] ? trim($mail['message_id'], '<> ') : null;
        if ($msgId && MarketingMessage::query()->where('message_id', $msgId)->exists()) {
            return false; // already taken (or one of ours)
        }
        $from = Str::lower(trim($mail['from']));
        $ids = array_values(array_filter(array_map(fn ($i) => trim((string) $i, '<> '), [$mail['in_reply_to'], ...$mail['references']])));
        $ours = array_values(array_filter($ids, fn ($i) => str_starts_with($i, 'mkt-')));

        // Bounce: "address not found" for one of our emails.
        if (preg_match('/^(mailer-daemon|postmaster)@/i', $from)) {
            preg_match_all('/mkt-\d+-[a-z0-9]{12}@[^\s>]+/i', $mail['text'], $m);
            $sent = MarketingMessage::query()->whereIn('message_id', array_unique([...$ours, ...($m[0] ?? [])]))->first();
            $prospect = $sent?->prospect
                ?? ($mail['failed_recipients'] ? MarketingProspect::query()->where('email', Str::lower(trim($mail['failed_recipients'])))->first() : null);
            if (! $prospect) {
                return false;
            }
            ($sent ?? $prospect->messages()->where('direction', 'out')->where('status', 'sent')->latest('id')->first())?->forceFill(['bounced_at' => now()])->save();
            $prospect->messages()->create(['direction' => 'in', 'kind' => 'bounce', 'subject' => Str::limit($mail['subject'], 250), 'body' => Str::limit($mail['text'], 5000), 'message_id' => $msgId, 'status' => 'received', 'received_at' => $mail['date'] ?? now()]);
            $this->outreach->stop($prospect, 'bounced');

            return true;
        }

        $prospect = $ours ? MarketingMessage::query()->whereIn('message_id', $ours)->first()?->prospect : null;
        $prospect ??= MarketingProspect::query()->where('email', $from)->whereNotIn('status', ['new', 'queued'])->first();
        if (! $prospect) {
            return false;
        }

        $text = trim($mail['text']);
        $prospect->messages()->create([
            'direction' => 'in', 'kind' => 'reply', 'subject' => Str::limit($mail['subject'], 250), 'body' => $text !== '' ? $text : '(empty message)',
            'message_id' => $msgId, 'in_reply_to' => $ours[0] ?? ($ids[0] ?? null), 'status' => 'received', 'received_at' => $mail['date'] ?? now(),
        ]);
        $prospect->increment('unread_replies');
        // A reply stops the automatic follow-up. "stop" / "unsubscribe" as the answer: never email again.
        if (preg_match('/^\s*(stop|unsubscribe|remove me|no thanks?)\b/i', self::newText($text))) {
            $this->outreach->stop($prospect, 'unsubscribed');
        } else {
            $prospect->forceFill([
                'replied_at' => now(), 'follow_up_at' => null,
                'status' => in_array($prospect->status, ['interested', 'converted', 'not_interested'], true) ? $prospect->status : 'replied',
            ])->save();
            $prospect->messages()->where('status', 'queued')->where('kind', 'follow_up')->update(['status' => 'cancelled', 'error' => 'Cancelled: the school replied.', 'updated_at' => now()]);
        }

        return true;
    }

    /** The reply without the quoted earlier email ("On … wrote:" and "> " lines). */
    public static function newText(string $text): string
    {
        $lines = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (preg_match('/^\s*>/', $line) || preg_match('/^On .+wrote:\s*$/i', $line) || preg_match('/^-{2,}\s*Original Message/i', $line) || preg_match('/^From:\s/i', $line)) {
                break;
            }
            $lines[] = $line;
        }

        return trim(implode("\n", $lines));
    }

    private function record(bool $ok, int $found, string $message): array
    {
        $r = ['at' => now()->toIso8601String(), 'ok' => $ok, 'found' => $found, 'message' => $message];
        $this->platform->set('marketing.inbox_last', $r);

        return $r;
    }
}
