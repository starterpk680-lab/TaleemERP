<?php

namespace App\Modules\Marketing;

use App\Core\Settings\PlatformSettings;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Super Admin → Marketing: introducing TaleemERP to schools by email, from the platform's
 * own address (MAIL_FROM_ADDRESS, info@), one personal plain-text email at a time.
 *
 * Sending is slow on purpose, to keep info@ out of spam folders (sign-up and password emails
 * come from it too): at most N a day (default 40), spaced several minutes apart, only in
 * working hours (Pakistan time). Every email has an unsubscribe link and Gmail's one-click
 * unsubscribe header; schools that unsubscribe, bounce or say no are never emailed again.
 * A school that does not reply gets one short follow-up (default after 4 days); a reply stops it.
 * Replies are read from the info@ inbox by MarketingInbox.
 */
class Outreach
{
    public const DEFAULTS = [
        'sender_name' => '',
        'daily_limit' => 40,
        'follow_up' => true,
        'follow_up_days' => 4,
        'send_from' => '09:00',
        'send_to' => '18:00',
        'read_replies' => true,
        'imap_host' => 'imap.hostinger.com',
        'imap_port' => 993,
    ];

    /** Minutes between automatic emails (plus a little randomness), so they never go out in a burst. */
    public const GAP_MINUTES = 7;

    public const TZ = 'Asia/Karachi';

    public function __construct(private PlatformSettings $platform) {}

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $saved = $this->platform->get('marketing.settings', []);

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    public function saveSettings(array $values): void
    {
        $this->platform->set('marketing.settings', array_intersect_key(array_merge($this->settings(), $values), self::DEFAULTS));
    }

    public function senderName(): string
    {
        return trim((string) $this->settings()['sender_name']) ?: 'The '.config('app.name').' team';
    }

    /* ------------------------------------------------------------------ Templates */

    /** @return array{subject: string, body: string} */
    public function render(MarketingTemplate|array $template, MarketingProspect $p): array
    {
        $t = $template instanceof MarketingTemplate ? $template->only(['subject', 'body']) : $template;
        $values = [
            '{school}' => $p->school_name,
            '{name}' => trim((string) $p->contact_name) ?: 'Sir/Madam',
            '{city}' => trim((string) $p->city),
            '{sender}' => $this->senderName(),
            '{site}' => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')),
        ];

        return [
            'subject' => trim(strtr((string) $t['subject'], $values)),
            'body' => trim(strtr((string) $t['body'], $values)),
        ];
    }

    public function footer(MarketingProspect $p): string
    {
        return "\n\n—\nIf you would prefer not to receive emails from ".config('app.name').', reply "stop" or open: '.$this->unsubscribeUrl($p);
    }

    public function unsubscribeUrl(MarketingProspect $p): string
    {
        return url('/unsubscribe/'.$p->unsubscribe_token);
    }

    /* ------------------------------------------------------------------ Queueing */

    /**
     * Queues the first email for each school (only schools not contacted yet), spaced out.
     *
     * @param  iterable<MarketingProspect>  $prospects
     * @return array{queued: int, skipped: int}
     */
    public function queueIntro(iterable $prospects, MarketingTemplate $template, ?User $by): array
    {
        $queued = 0;
        $skipped = 0;
        $at = $this->nextSlot($this->lastScheduled());
        foreach ($prospects as $p) {
            if ($p->status !== 'new') {
                $skipped++;

                continue;
            }
            $mail = $this->render($template, $p);
            DB::transaction(function () use ($p, $mail, $template, $by, $at) {
                $p->messages()->create([
                    'direction' => 'out', 'kind' => 'intro', 'subject' => $mail['subject'], 'body' => $mail['body'],
                    'status' => 'queued', 'send_after' => $at, 'template_id' => $template->id, 'created_by' => $by?->id,
                ]);
                $p->forceFill(['status' => 'queued'])->save();
            });
            $queued++;
            $at = $this->nextSlot($at->addMinutes(self::GAP_MINUTES)->addSeconds(random_int(0, 150)));
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /** Schools emailed once, no reply, follow-up time reached: one short follow-up each. */
    public function queueFollowUps(): int
    {
        $s = $this->settings();
        if (! $s['follow_up']) {
            return 0;
        }
        $template = MarketingTemplate::query()->where('kind', 'follow_up')->orderByDesc('is_default')->orderBy('id')->first();
        if (! $template) {
            return 0;
        }
        $count = 0;
        $at = $this->nextSlot($this->lastScheduled());
        $due = MarketingProspect::query()->where('status', 'contacted')->where('followed_up', false)->whereNotNull('follow_up_at')->where('follow_up_at', '<=', now())->limit(200)->get();
        foreach ($due as $p) {
            $first = $p->messages()->where('direction', 'out')->where('status', 'sent')->orderBy('id')->first();
            $mail = $this->render($template, $p);
            $p->messages()->create([
                'direction' => 'out', 'kind' => 'follow_up',
                'subject' => $first ? 'Re: '.preg_replace('/^(re:\s*)+/i', '', (string) $first->subject) : $mail['subject'],
                'body' => $mail['body'], 'in_reply_to' => $first?->message_id,
                'status' => 'queued', 'send_after' => $at, 'template_id' => $template->id,
            ]);
            $p->forceFill(['followed_up' => true, 'follow_up_at' => null])->save();
            $count++;
            $at = $this->nextSlot($at->addMinutes(self::GAP_MINUTES)->addSeconds(random_int(0, 150)));
        }

        return $count;
    }

    /* ------------------------------------------------------------------ Sending */

    /** Every few minutes (scheduler): sends what is due, inside working hours and the daily limit. */
    public function sendDue(int $maxPerRun = 3): int
    {
        if (! $this->inWindow(now())) {
            return 0;
        }
        $left = (int) $this->settings()['daily_limit'] - $this->sentToday();
        if ($left <= 0) {
            return 0;
        }
        $due = MarketingMessage::query()->with('prospect')->where('direction', 'out')->where('status', 'queued')->whereIn('kind', ['intro', 'follow_up'])
            ->where('send_after', '<=', now())->orderBy('send_after')->limit(min($left, $maxPerRun))->get();
        $sent = 0;
        foreach ($due as $m) {
            if (! $m->prospect || ! $m->prospect->canEmail() || ($m->kind === 'follow_up' && $m->prospect->replied_at)) {
                $m->forceFill(['status' => 'cancelled', 'error' => 'Not sent: the school replied, unsubscribed or was marked not to email.'])->save();

                continue;
            }
            $sent += $this->deliver($m) ? 1 : 0;
        }

        return $sent;
    }

    /** A reply written in the conversation: sent straight away (not counted in the daily limit). */
    public function reply(MarketingProspect $p, string $body, ?User $by): MarketingMessage
    {
        $last = $p->messages()->whereNotNull('message_id')->orderByDesc('id')->first();
        $firstSubject = $p->messages()->whereNotNull('subject')->orderBy('id')->value('subject');
        $m = $p->messages()->create([
            'direction' => 'out', 'kind' => 'manual',
            'subject' => 'Re: '.preg_replace('/^(re:\s*)+/i', '', (string) ($firstSubject ?: config('app.name'))),
            'body' => trim($body), 'in_reply_to' => $last?->message_id, 'status' => 'queued', 'send_after' => now(), 'created_by' => $by?->id,
        ]);
        $this->deliver($m);

        return $m->refresh();
    }

    public function deliver(MarketingMessage $m): bool
    {
        $p = $m->prospect;
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'taleemerp.local';
        $id = 'mkt-'.$m->id.'-'.Str::lower(Str::random(12)).'@'.$host;
        $from = (string) config('mail.from.address');
        $fromName = trim((string) $this->settings()['sender_name']) !== '' ? $this->senderName().' from '.config('app.name') : config('app.name');
        $references = array_values(array_filter(array_unique([
            ...$p->messages()->whereNotNull('message_id')->where('id', '<', $m->id)->orderBy('id')->limit(10)->pluck('message_id')->all(),
        ])));

        try {
            Mail::raw($m->body.$this->footer($p), function (Message $mail) use ($m, $p, $id, $from, $fromName, $references) {
                $mail->from($from, $fromName)->replyTo($from, $fromName)->to($p->email, $p->contact_name ?: null)->subject((string) $m->subject);
                $headers = $mail->getSymfonyMessage()->getHeaders();
                $headers->addIdHeader('Message-ID', $id);
                if ($m->in_reply_to) {
                    $headers->addIdHeader('In-Reply-To', $m->in_reply_to);
                }
                if ($references) {
                    $headers->addIdHeader('References', $references);
                }
                // Gmail / Yahoo one-click unsubscribe (required for senders who email many people).
                $headers->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl($p).'>, <mailto:'.$from.'?subject=unsubscribe>');
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        } catch (Throwable $e) {
            Log::warning('Marketing email failed: '.$e->getMessage());
            $m->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 480)])->save();
            if ($p->status === 'queued') {
                $p->forceFill(['status' => 'new'])->save();
            }

            return false;
        }

        $m->forceFill(['status' => 'sent', 'sent_at' => now(), 'message_id' => $id, 'error' => null])->save();
        $s = $this->settings();
        $p->forceFill(array_filter([
            'last_contacted_at' => now(),
            'status' => in_array($p->status, ['new', 'queued'], true) ? 'contacted' : null,
            'follow_up_at' => $m->kind === 'intro' && $s['follow_up'] && ! $p->followed_up ? now()->addDays(max(1, (int) $s['follow_up_days'])) : null,
        ], fn ($v) => $v !== null))->save();

        return true;
    }

    /** Automatic emails sent today (Pakistan date); manual replies do not count. */
    public function sentToday(): int
    {
        $start = now()->setTimezone(self::TZ)->startOfDay()->utc();

        return MarketingMessage::query()->where('direction', 'out')->where('status', 'sent')->whereIn('kind', ['intro', 'follow_up'])->where('sent_at', '>=', $start)->count();
    }

    public function waiting(): int
    {
        return MarketingMessage::query()->where('direction', 'out')->where('status', 'queued')->count();
    }

    /* ------------------------------------------------------------------ Unsubscribe */

    public function unsubscribe(string $token): ?MarketingProspect
    {
        $p = MarketingProspect::query()->where('unsubscribe_token', $token)->first();
        if (! $p) {
            return null;
        }
        $this->stop($p, 'unsubscribed');

        return $p;
    }

    /** Never email this school again automatically; waiting emails are cancelled. */
    public function stop(MarketingProspect $p, string $status): void
    {
        $p->forceFill(['status' => $status, 'follow_up_at' => null])->save();
        $p->messages()->where('status', 'queued')->update(['status' => 'cancelled', 'error' => 'Cancelled: '.(MarketingProspect::STATUSES[$status] ?? $status).'.', 'updated_at' => now()]);
    }

    /* ------------------------------------------------------------------ Working hours */

    public function inWindow(CarbonInterface $at): bool
    {
        $s = $this->settings();
        $local = $at->copy()->setTimezone(self::TZ);
        if ($local->isSunday()) {
            return false;
        }
        $hm = $local->format('H:i');

        return $hm >= $s['send_from'] && $hm < $s['send_to'];
    }

    /** The given time, or the start of the next working-hours window (Mon–Sat). */
    public function nextSlot(CarbonInterface $at): CarbonInterface
    {
        $s = $this->settings();
        $local = $at->copy()->setTimezone(self::TZ);
        for ($i = 0; $i < 8 && ! $this->inWindow($local); $i++) {
            $start = $local->copy()->setTimeFromTimeString($s['send_from']);
            $local = $local->lt($start) && ! $local->isSunday() ? $start : $local->copy()->addDay()->setTimeFromTimeString($s['send_from']);
        }

        return $local->utc();
    }

    private function lastScheduled(): CarbonInterface
    {
        $last = MarketingMessage::query()->where('direction', 'out')->where('status', 'queued')->max('send_after');

        // After the last waiting email (plus the gap); straight away when nothing is waiting.
        return $last ? now()->parse($last)->addMinutes(self::GAP_MINUTES)->max(now()) : now();
    }
}
