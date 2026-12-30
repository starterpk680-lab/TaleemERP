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
        // personal: plain text like a normal email from one person (more often in Gmail's Primary tab).
        // tracked: adds an HTML copy with open image, tracked link and bulk-mail unsubscribe headers
        //          (shows opens/clicks, but Gmail more often files it under Promotions).
        'style' => 'personal',
        // SMS go through the Super Admin's own phone (see OutreachSms).
        'sms_daily_limit' => 20,
    ];

    public const STYLES = ['personal', 'tracked'];

    /** A sent email counts as delivered when no bounce came back within this time. */
    public const DELIVERED_AFTER_MINUTES = 120;

    /** Minutes between automatic emails (plus a little randomness), so they never go out in a burst. */
    public const GAP_MINUTES = 7;

    public const TZ = 'Asia/Karachi';

    /** Between the English and the Urdu of one email. */
    private const BETWEEN = "\n\n— — —\n\n";

    public function __construct(private PlatformSettings $platform, private OutreachSms $sms) {}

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

    /**
     * [lang] en, ur or both: an email then has the Urdu under the English. A template without Urdu gives English.
     *
     * @return array{subject: string, body: string, lang: string}
     */
    public function render(MarketingTemplate $template, MarketingProspect $p, string $lang = 'en'): array
    {
        $lang = filled($template->body_ur) ? $lang : 'en';
        $site = preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'));
        $fill = fn (?string $text, bool $ur) => trim(strtr((string) $text, [
            '{school}' => $p->school_name,
            '{name}' => trim((string) $p->contact_name) ?: ($ur ? 'جناب' : 'Sir/Madam'),
            '{city}' => trim((string) $p->city),
            '{sender}' => $ur && trim((string) $this->settings()['sender_name']) === '' ? config('app.name').' ٹیم' : $this->senderName(),
            '{site}' => $site,
        ]));
        $en = ['subject' => $fill($template->subject, false), 'body' => $fill($template->body, false)];
        $ur = ['subject' => $fill($template->subject_ur, true) ?: $en['subject'], 'body' => $fill($template->body_ur, true)];

        return match ($lang) {
            'ur' => $ur,
            'both' => ['subject' => $en['subject'] === $ur['subject'] ? $en['subject'] : "{$en['subject']} | {$ur['subject']}", 'body' => $en['body'].self::BETWEEN.$ur['body']],
            default => $en,
        } + ['lang' => $lang];
    }

    /** The language of a text written by hand: a line of Urdu, a line of English, or both. */
    public static function langOf(string $text): string
    {
        $lines = collect(preg_split('/\R/u', $text));
        $ur = $lines->contains(fn ($l) => self::isUrdu($l));
        $en = $lines->contains(fn ($l) => ! self::isUrdu($l) && preg_match_all('/[A-Za-z]{2,}/', $l) >= 3);

        return $ur ? ($en ? 'both' : 'ur') : 'en';
    }

    /** The line reads from right to left: its first letter is Urdu, or it has more Urdu than Latin letters. */
    private static function isUrdu(string $line): bool
    {
        return preg_match('/^[^\p{L}]*\p{Arabic}/u', $line) === 1 || preg_match_all('/\p{Arabic}/u', $line) > preg_match_all('/\p{Latin}/u', $line);
    }

    /** Plain text has no direction: a mark at both ends keeps full stops and names of an Urdu line in place. */
    public static function rightToLeft(string $text): string
    {
        return preg_replace_callback('/^.+$/mu', fn ($m) => self::isUrdu($m[0]) ? "\u{200F}{$m[0]}\u{200F}" : $m[0], $text);
    }

    public function tracking(): bool
    {
        return $this->settings()['style'] === 'tracked';
    }

    public function footer(MarketingProspect $p, string $lang = 'en'): string
    {
        $name = config('app.name');
        // A personal email: a sentence, no link. Replies with "stop" are picked up by the inbox reader.
        $en = $this->tracking() ? "If you would prefer not to receive emails from {$name}, reply \"stop\" or open: ".$this->unsubscribeUrl($p) : "If you'd rather I didn't email again, just reply \"stop\".";
        $ur = 'اگر آپ مزید ای میل نہیں چاہتے تو جواب میں صرف "stop" لکھ دیں۔';

        return ($this->tracking() ? "\n\n—\n" : "\n\n").match ($lang) {
            'ur' => $this->tracking() ? $ur."\n".$this->unsubscribeUrl($p) : $ur,
            'both' => $en."\n".$ur,
            default => $en,
        };
    }

    /**
     * The HTML copy of a plain-text email: the same words, a link to the website that goes
     * through /m/c/{token} (counts the click), and a 1×1 image /m/o/{token}.gif (counts the open).
     */
    public function html(string $body, MarketingProspect $p, string $token): string
    {
        $site = preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'));
        $e = fn (string $t) => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $link = '<a href="'.$e(url('/m/c/'.$token)).'" style="color:#0f766e">'.$e($site).'</a>';
        $paragraphs = array_map(
            fn (string $para) => (self::isUrdu($para) ? '<p dir="rtl" lang="ur" style="margin:0 0 14px;text-align:right;line-height:2">' : '<p style="margin:0 0 14px">').str_replace($e($site), $link, nl2br($e(trim($para)), false)).'</p>',
            array_filter(preg_split('/\R{2,}/', trim($body)), fn ($x) => trim($x) !== ''),
        );
        if (! str_contains($body, $site)) {
            // Tracked style needs the website link to count clicks; add it under the message.
            $paragraphs[] = '<p style="margin:0 0 14px">'.$link.'</p>';
        }
        $footer = '<p style="margin:22px 0 0;font-size:12px;color:#6b7280">If you would prefer not to receive emails from '.$e((string) config('app.name'))
            .', reply "stop" or <a href="'.$e($this->unsubscribeUrl($p)).'" style="color:#6b7280">unsubscribe</a>.</p>';
        $pixel = '<img src="'.$e(url('/m/o/'.$token.'.gif')).'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0">';

        return '<!DOCTYPE html><html><body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#111827">'
            .'<div style="max-width:600px">'.implode('', $paragraphs).$footer.'</div>'.$pixel.'</body></html>';
    }

    /* ------------------------------------------------------------------ Tracking */

    /** The 1×1 image was loaded. Loads in the first seconds after sending are mail scanners, not people. */
    public function recordOpen(string $token): void
    {
        $m = $this->tracked($token);
        if (! $m || $m->sent_at->gt(now()->subSeconds(20))) {
            return;
        }
        $m->forceFill(['opened_at' => $m->opened_at ?? now(), 'last_opened_at' => now(), 'open_count' => $m->open_count + 1])->save();
        $p = $m->prospect;
        if ($p && ! $p->opened_at) {
            $p->forceFill(['opened_at' => now()])->save();
        }
    }

    /** The website link was clicked (a click also means the email was opened). */
    public function recordClick(string $token): void
    {
        $m = $this->tracked($token);
        if (! $m) {
            return;
        }
        $m->forceFill(['clicked_at' => $m->clicked_at ?? now(), 'click_count' => $m->click_count + 1, 'opened_at' => $m->opened_at ?? now(), 'last_opened_at' => $m->last_opened_at ?? now(), 'open_count' => max(1, $m->open_count)])->save();
        $p = $m->prospect;
        $p?->forceFill(['clicked_at' => $p->clicked_at ?? now(), 'opened_at' => $p->opened_at ?? now()])->save();
    }

    /** @return array{sent: int, delivered: int, opened: int, clicked: int, replied: int, bounced: int, texted: int} schools, all time */
    public function stats(): array
    {
        $q = fn () => MarketingProspect::query()->whereHas('messages', fn ($m) => $m->where('direction', 'out')->where('channel', 'email')->where('status', 'sent'));

        return [
            'sent' => $q()->count(),
            'delivered' => $q()->where('status', '!=', 'bounced')->count(),
            'opened' => $q()->whereNotNull('opened_at')->count(),
            'clicked' => $q()->whereNotNull('clicked_at')->count(),
            'replied' => $q()->whereNotNull('replied_at')->count(),
            'bounced' => $q()->where('status', 'bounced')->count(),
            'texted' => MarketingProspect::query()->whereHas('messages', fn ($m) => $m->where('direction', 'out')->where('channel', '!=', 'email')->whereIn('status', ['sent', 'delivered', 'manual']))->count(),
        ];
    }

    private function tracked(string $token): ?MarketingMessage
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        return MarketingMessage::query()->with('prospect')->where('track_token', $token)->where('direction', 'out')->where('status', 'sent')->first();
    }

    public function unsubscribeUrl(MarketingProspect $p): string
    {
        return url('/unsubscribe/'.$p->unsubscribe_token);
    }

    /* ------------------------------------------------------------------ Queueing */

    /**
     * Queues the first email or SMS for each school (only schools not contacted yet), spaced out.
     * An SMS template goes by SMS, to schools that agreed to it, once to each number.
     *
     * [lang] both: one email with both texts, or two SMS a minute apart (Urdu in an SMS with English would
     * make the English cost double). A school that got one language gets only the other.
     *
     * @param  iterable<MarketingProspect>  $prospects
     * @return array{queued: int, skipped: int, messages: int} schools queued and skipped, and messages made
     */
    public function queueIntro(iterable $prospects, MarketingTemplate $template, ?User $by, string $lang = 'en'): array
    {
        $queued = 0;
        $skipped = 0;
        $made = 0;
        $sms = $template->kind === 'sms';
        $wanted = blank($template->body_ur) ? ['en'] : ($lang === 'both' ? ['en', 'ur'] : [$lang]);
        $at = $this->nextSlot($this->lastScheduled($sms ? 'sms' : 'email'));
        foreach ($prospects as $p) {
            $langs = array_values(array_intersect($wanted, $p->mayGet($sms ? 'sms' : 'email')));
            if ($sms) {
                $langs = array_values(array_filter($langs, fn ($l) => ! $this->textedBefore($p, $l)));
            }
            if (! $langs) {
                $skipped++;

                continue;
            }
            $texts = array_map(fn ($l) => $this->render($template, $p, $l), $sms || count($langs) === 1 ? $langs : ['both']);
            DB::transaction(function () use ($p, $texts, $template, $by, $at, $sms) {
                foreach ($texts as $i => $text) {
                    $p->messages()->create([
                        'direction' => 'out', 'kind' => 'intro', 'channel' => $sms ? 'sms' : 'email', 'lang' => $text['lang'], 'subject' => $sms ? null : $text['subject'], 'body' => $text['body'],
                        'status' => 'queued', 'send_after' => $at->copy()->addMinutes($i), 'template_id' => $template->id, 'created_by' => $by?->id,
                    ]);
                }
                if ($p->status === 'new') {
                    $p->forceFill(['status' => 'queued'])->save();
                }
            });
            $p->unsetRelation('messages');
            $made += count($texts);
            $queued++;
            $at = $this->nextSlot($at->addMinutes(self::GAP_MINUTES)->addSeconds(random_int(0, 150)));
        }

        return ['queued' => $queued, 'skipped' => $skipped, 'messages' => $made];
    }

    /** Schools emailed once, no reply, follow-up time reached: one short follow-up each, in the language of the first email. */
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
            $first = $p->messages()->where('direction', 'out')->where('channel', 'email')->where('status', 'sent')->orderBy('id')->first();
            $got = $p->got('email');
            $mail = $this->render($template, $p, count($got) === 2 ? 'both' : ($got[0] ?? 'en'));
            $p->messages()->create([
                'direction' => 'out', 'kind' => 'follow_up', 'lang' => $mail['lang'],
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
        $s = $this->settings();

        return $this->sendDueBy('email', (int) $s['daily_limit'], $maxPerRun)
            + ($this->sms->ready() ? $this->sendDueBy('sms', (int) $s['sms_daily_limit'], $maxPerRun) : 0); // without a phone they wait
    }

    private function sendDueBy(string $channel, int $limit, int $maxPerRun): int
    {
        $left = $limit - $this->sentToday($channel);
        if ($left <= 0) {
            return 0;
        }
        $due = MarketingMessage::query()->with('prospect')->where('direction', 'out')->where('channel', $channel)->where('status', 'queued')->whereIn('kind', ['intro', 'follow_up'])
            ->where('send_after', '<=', now())->orderBy('send_after')->limit(min($left, $maxPerRun))->get();
        $sent = 0;
        foreach ($due as $m) {
            if (! $m->prospect || ! ($channel === 'sms' ? $m->prospect->canSms() : $m->prospect->canEmail()) || $m->prospect->replied_at) {
                $m->forceFill(['status' => 'cancelled', 'error' => 'Not sent: the school replied, unsubscribed or was marked not to be contacted.'])->save();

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
            'lang' => self::langOf($body), 'body' => trim($body), 'in_reply_to' => $last?->message_id, 'status' => 'queued', 'send_after' => now(), 'created_by' => $by?->id,
        ]);
        $this->deliver($m);

        return $m->refresh();
    }

    /** An SMS written in the conversation: handed to the phone straight away. */
    public function text(MarketingProspect $p, string $body, ?User $by): MarketingMessage
    {
        $m = $p->messages()->create(['direction' => 'out', 'kind' => 'manual', 'channel' => 'sms', 'lang' => self::langOf($body), 'body' => trim($body), 'status' => 'queued', 'send_after' => now(), 'created_by' => $by?->id]);
        if ($this->deliver($m)) {
            $this->dropIntro($p);
        }

        return $m->refresh();
    }

    /** Opened in WhatsApp or the SMS app of the Super Admin's own phone, who sends it there himself. */
    public function noteOpened(MarketingProspect $p, string $channel, string $body, ?User $by): void
    {
        $p->messages()->create(['direction' => 'out', 'kind' => 'manual', 'channel' => $channel, 'lang' => self::langOf($body), 'body' => trim($body), 'status' => 'manual', 'sent_at' => now(), 'created_by' => $by?->id]);
        $this->sms->contacted($p);
        $this->dropIntro($p);
    }

    /** Written to by hand: an automatic first message that still waits would now come on top. */
    private function dropIntro(MarketingProspect $p): void
    {
        $p->messages()->where('status', 'queued')->where('kind', 'intro')->update(['status' => 'cancelled', 'error' => 'Cancelled: you wrote to them yourself.', 'updated_at' => now()]);
    }

    /** The number got an SMS in this language already, perhaps under another school of the same owner. */
    private function textedBefore(MarketingProspect $p, string $lang): bool
    {
        return MarketingMessage::query()->where('direction', 'out')->where('channel', 'sms')->whereIn('lang', [$lang, 'both'])->whereIn('status', ['queued', 'handed', 'sent', 'delivered'])
            ->whereHas('prospect', fn ($q) => $q->where('sms_to', $p->sms_to))->exists();
    }

    public function deliver(MarketingMessage $m): bool
    {
        if ($m->channel === 'sms') {
            return $this->sms->deliver($m);
        }
        $p = $m->prospect;
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'taleemerp.local';
        $id = 'mkt-'.$m->id.'-'.Str::lower(Str::random(12)).'@'.$host;
        $from = (string) config('mail.from.address');
        $fromName = trim((string) $this->settings()['sender_name']) !== '' ? $this->senderName().' from '.config('app.name') : config('app.name');
        $track = $this->tracking();
        if ($track && ! $m->track_token) {
            $m->forceFill(['track_token' => Str::random(40)])->save();
        }
        $html = $track ? $this->html($m->body, $p, (string) $m->track_token) : null;
        $references = array_values(array_filter(array_unique([
            ...$p->messages()->whereNotNull('message_id')->where('id', '<', $m->id)->orderBy('id')->limit(10)->pluck('message_id')->all(),
        ])));

        try {
            Mail::raw(self::rightToLeft($m->body.$this->footer($p, (string) ($m->lang ?? 'en'))), function (Message $mail) use ($m, $p, $id, $from, $fromName, $references, $html, $track) {
                if ($html !== null) {
                    // Same words as the plain text, plus the open pixel and the tracked site link.
                    $mail->getSymfonyMessage()->html($html);
                }
                $mail->from($from, $fromName)->replyTo($from, $fromName)->to($p->email, $p->contact_name ?: null)->subject((string) $m->subject);
                $headers = $mail->getSymfonyMessage()->getHeaders();
                $headers->addIdHeader('Message-ID', $id);
                if ($m->in_reply_to) {
                    $headers->addIdHeader('In-Reply-To', $m->in_reply_to);
                }
                if ($references) {
                    $headers->addIdHeader('References', $references);
                }
                if ($track) {
                    // Gmail / Yahoo one-click unsubscribe. Marks the email as bulk mail (Promotions), so only in
                    // tracked style; Gmail requires it only from senders of 5,000+ emails a day.
                    $headers->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl($p).'>, <mailto:'.$from.'?subject=unsubscribe>');
                    $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                }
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

    /** Automatic emails or SMS sent today (Pakistan date); manual replies do not count. */
    public function sentToday(string $channel = 'email'): int
    {
        $start = now()->setTimezone(self::TZ)->startOfDay()->utc();

        return MarketingMessage::query()->where('direction', 'out')->where('channel', $channel)->whereIn('status', ['sent', 'handed', 'delivered'])->whereIn('kind', ['intro', 'follow_up'])->where('sent_at', '>=', $start)->count();
    }

    public function waiting(string $channel = 'email'): int
    {
        return MarketingMessage::query()->where('direction', 'out')->where('channel', $channel)->where('status', 'queued')->count();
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

    /** Never write to this school again automatically; waiting messages are cancelled. */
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

    private function lastScheduled(string $channel = 'email'): CarbonInterface
    {
        $last = MarketingMessage::query()->where('direction', 'out')->where('channel', $channel)->where('status', 'queued')->max('send_after');

        // After the last waiting email (plus the gap); straight away when nothing is waiting.
        return $last ? now()->parse($last)->addMinutes(self::GAP_MINUTES)->max(now()) : now();
    }
}
