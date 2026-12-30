<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Communication\SmsPhone;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Modules\Communication\SmsPhoneHealth;
use App\Modules\Marketing\MarketingInbox;
use App\Modules\Marketing\Outreach;
use App\Modules\Marketing\OutreachSms;
use App\Modules\Platform\Services\AppReleases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/** Super Admin → Marketing: schools to introduce TaleemERP to, templates, conversations. */
class MarketingController extends Controller
{
    private const FILTERS = [
        'all' => null,
        'new' => ['new'],
        'queued' => ['queued'],
        'contacted' => ['contacted'],
        'replied' => ['replied'],
        'interested' => ['interested'],
        'converted' => ['converted'],
        'stopped' => ['unsubscribed', 'bounced', 'not_interested'],
    ];

    public function __construct(private Outreach $outreach, private MarketingInbox $inbox, private AuditLogger $audit, private OutreachSms $sms) {}

    public function index(Request $request): Response
    {
        $this->sms->sync();
        $status = array_key_exists((string) $request->query('status'), self::FILTERS) ? (string) $request->query('status') : 'all';
        $search = trim((string) $request->query('search', ''));
        $items = MarketingProspect::query()->with('messages:id,prospect_id,direction,channel,status,lang')
            ->when(self::FILTERS[$status], fn ($q, $in) => $q->whereIn('status', $in))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('school_name', 'like', "%{$search}%")->orWhere('contact_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                ->when(ltrim((string) preg_replace('/\D/', '', $search), '0'), fn ($x, $digits) => strlen($digits) >= 4 ? $x->orWhere('sms_to', 'like', "%{$digits}%") : $x)))
            ->orderByDesc('unread_replies')->orderByRaw("FIELD(status, 'replied', 'interested', 'contacted', 'queued', 'new') desc")->latest('id')
            ->paginate(25)->withQueryString()
            ->through(fn (MarketingProspect $p) => [
                ...$p->only(['id', 'school_name', 'contact_name', 'email', 'phone', 'city', 'status', 'notes', 'unread_replies', 'followed_up', 'sms_ok', 'sms_to', 'whatsapp']),
                'can_email' => $p->canEmail(),
                'can_sms' => $p->canSms(),
                'send' => ['email' => $p->mayGet('email'), 'sms' => $p->mayGet('sms')],
                'got' => $p->got(),
                'last_contacted_at' => $p->last_contacted_at?->toIso8601String(),
                'opened_at' => $p->opened_at?->toIso8601String(),
                'clicked_at' => $p->clicked_at?->toIso8601String(),
                'replied_at' => $p->replied_at?->toIso8601String(),
                'follow_up_at' => $p->follow_up_at?->toIso8601String(),
            ]);
        $unchecked = MarketingProspect::query()->whereNotNull('sms_to')->whereNull('whatsapp')->whereNotIn('status', MarketingProspect::DO_NOT_CONTACT);
        $counts = MarketingProspect::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('admin/marketing/index', [
            'items' => $items,
            'filters' => ['status' => $status, 'search' => $search],
            'toCheck' => ['total' => $unchecked->count(), 'schools' => $unchecked->orderBy('id')->limit(50)->get(['id', 'school_name', 'contact_name', 'phone', 'sms_to'])],
            'statuses' => MarketingProspect::STATUSES,
            'counts' => [
                ...collect(self::FILTERS)->map(fn ($in) => $in === null ? $counts->sum() : collect($in)->sum(fn ($s) => (int) ($counts[$s] ?? 0)))->all(),
                'unread' => (int) MarketingProspect::query()->sum('unread_replies'),
            ],
            'templates' => MarketingTemplate::query()->orderBy('kind')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'kind', 'subject', 'body', 'subject_ur', 'body_ur', 'is_default']),
            'kinds' => MarketingTemplate::KINDS,
            'placeholders' => MarketingTemplate::PLACEHOLDERS,
            'settings' => $this->outreach->settings(),
            'sending' => [
                'sent_today' => $this->outreach->sentToday(),
                'waiting' => $this->outreach->waiting(),
                'from' => config('mail.from.address'),
                'sender' => $this->outreach->senderName(),
                'inbox' => $this->inbox->lastCheck(),
                'inbox_ready' => $this->inbox->configured(),
                'sms_today' => $this->outreach->sentToday('sms'),
                'sms_waiting' => $this->outreach->waiting('sms'),
                'sms_ready' => $this->sms->ready(),
                'mail_password_set' => filled(config('mail.mailers.smtp.password')),
            ],
            'stats' => $this->outreach->stats(),
            'phones' => $this->sms->phones()->map(fn (SmsPhone $p) => [
                ...$p->only(['id', 'name', 'sims', 'sim_slot', 'paused', 'battery']), 'last_seen_at' => $p->last_seen_at?->toIso8601String(),
                'status' => SmsPhoneHealth::of($p)['status'], 'status_label' => SmsPhoneHealth::of($p)['label'], 'sms_allowed' => $p->device['sms_allowed'] ?? null,
            ]),
            'smsAppUrl' => app(AppReleases::class)->latest('sms') ? url('/download') : config('taleem.sms_app_url'),
            'pairing' => session('pairing'),
        ]);
    }

    /* ------------------------------------------------------------------ Schools */

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProspect($request);
        $p = MarketingProspect::query()->create([...$data, 'status' => 'new']);
        $p->forceFill(['created_by' => $request->user()->id])->save();
        $this->toast("{$p->school_name} added.");

        return back();
    }

    public function update(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $this->validateProspect($request, $prospect);
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(MarketingProspect::STATUSES))]])['status'] ?? null;
        $prospect->fill($data)->save();
        if ($status && $status !== $prospect->status) {
            in_array($status, MarketingProspect::DO_NOT_EMAIL, true) ? $this->outreach->stop($prospect, $status) : $prospect->forceFill(['status' => $status])->save();
        }
        $this->toast('Saved.');

        return back();
    }

    public function destroy(MarketingProspect $prospect): RedirectResponse
    {
        $name = $prospect->school_name;
        $prospect->delete();
        $this->toast("{$name} removed from the list.");

        return redirect('/admin/marketing');
    }

    /**
     * CSV or Excel: school, name (owner/principal), email, phone, city, agreed. An email or a mobile number
     * is needed. Duplicates and bad emails are skipped. Only "yes" under "agreed" allows SMS from our phone.
     */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx']]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $reader = in_array($ext, ['csv', 'txt'], true) ? new CsvReader : new XlsxReader;
        $added = 0;
        $skipped = 0;
        $map = null;
        try {
            $reader->open($file->getRealPath());
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = array_map(fn ($c) => trim((string) ($c instanceof \DateTimeInterface ? $c->format('Y-m-d') : $c)), $row->toArray());
                    if ($map === null) {
                        $map = $this->columns($cells);
                        if (! isset($map['school_name']) || ! (isset($map['email']) || isset($map['phone']))) {
                            $reader->close();

                            return back()->withErrors(['file' => 'The first row must name the columns: school, name, email, phone, city, agreed (school, and email or phone, are needed).']);
                        }

                        continue;
                    }
                    if ($added + $skipped >= 5000) {
                        break 2;
                    }
                    $get = fn (string $k) => isset($map[$k]) ? ($cells[$map[$k]] ?? '') : '';
                    $email = Str::lower($get('email'));
                    $mobile = PhoneNumber::normalize($get('phone'));
                    $known = $email !== ''
                        ? ! filter_var($email, FILTER_VALIDATE_EMAIL) || MarketingProspect::query()->where('email', $email)->exists()
                        : ! $mobile || MarketingProspect::query()->where('sms_to', $mobile)->exists();
                    if ($get('school_name') === '' || $known) {
                        $skipped++;

                        continue;
                    }
                    $p = MarketingProspect::query()->create([
                        'school_name' => Str::limit($get('school_name'), 185, ''), 'contact_name' => Str::limit($get('contact_name'), 115, '') ?: null,
                        'email' => $email ?: null, 'sms_ok' => $mobile && in_array(Str::lower($get('agreed')), ['yes', 'y', '1', 'true', 'haan', 'han', 'ji'], true), 'phone' => Str::limit($get('phone'), 38, '') ?: null, 'city' => Str::limit($get('city'), 78, '') ?: null, 'status' => 'new',
                    ]);
                    $p->forceFill(['created_by' => $request->user()->id])->save();
                    $added++;
                }
                break; // first sheet only
            }
            $reader->close();
        } catch (Throwable $e) {
            return back()->withErrors(['file' => 'Could not read the file. Save it as CSV or Excel (.xlsx) and try again.']);
        }
        $this->toast("{$added} school".($added === 1 ? '' : 's').' added'.($skipped ? ", {$skipped} skipped (no school name, no valid email or mobile number, or already on the list)." : '.'));

        return back();
    }

    /* ------------------------------------------------------------------ Sending */

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
            'template_id' => ['required', Rule::exists('marketing_templates', 'id')->whereIn('kind', ['intro', 'sms'])],
            'lang' => ['sometimes', Rule::in(['en', 'ur', 'both'])],
        ]);
        $lang = $data['lang'] ?? 'en';
        $template = MarketingTemplate::query()->findOrFail($data['template_id']);
        $sms = $template->kind === 'sms';
        if ($sms && ! $this->sms->ready()) {
            return back()->withErrors(['template_id' => 'Connect your phone first: Marketing → Settings → SMS.']);
        }
        if ($lang !== 'en' && blank($template->body_ur)) {
            return back()->withErrors(['template_id' => 'This template has no Urdu text yet. Add it under Templates.']);
        }
        $r = $this->outreach->queueIntro(MarketingProspect::query()->with('messages')->whereIn('id', $data['ids'])->orderBy('id')->get(), $template, $request->user(), $lang);
        $this->audit->log('marketing.queued', null, "Queued {$r['messages']} introduction ".($sms ? 'SMS' : 'emails')." for {$r['queued']} schools ({$template->name}, {$lang})", userId: $request->user()->id);
        $limit = (int) $this->outreach->settings()[$sms ? 'sms_daily_limit' : 'daily_limit'];
        $this->toast($r['queued']
            ? "{$r['messages']} ".($sms ? 'SMS' : 'email'.($r['messages'] === 1 ? '' : 's'))." to {$r['queued']} school".($r['queued'] === 1 ? '' : 's')." will go out a few minutes apart (up to {$limit} a day, working hours).".($r['skipped'] ? " {$r['skipped']} skipped: they got it already, or have ".($sms ? 'no mobile number that may be texted.' : 'no email.') : '')
            : 'Nothing to send: the selected schools got it already, or '.($sms ? 'have no mobile number that may be texted.' : 'have no email.'), $r['queued'] ? 'success' : 'warning');

        return back();
    }

    public function show(MarketingProspect $prospect): Response
    {
        $prospect->forceFill(['unread_replies' => 0])->saveQuietly();
        $this->sms->sync($prospect);
        $sms = MarketingTemplate::query()->where('kind', 'sms')->orderByDesc('is_default')->orderBy('name')->get();

        return Inertia::render('admin/marketing/show', [
            'prospect' => [
                ...$prospect->only(['id', 'school_name', 'contact_name', 'email', 'phone', 'city', 'status', 'notes', 'followed_up', 'sms_ok', 'sms_to', 'whatsapp']),
                'can_sms' => $prospect->canSms(),
                'may_contact' => $prospect->mayContact(),
                'follow_up_at' => $prospect->follow_up_at?->toIso8601String(),
                'can_email' => $prospect->canEmail(),
                'unsubscribe_url' => $this->outreach->unsubscribeUrl($prospect),
            ],
            'messages' => $prospect->messages()->orderBy('id')->get()->map(fn (MarketingMessage $m) => [
                ...$m->only(['id', 'direction', 'kind', 'channel', 'lang', 'subject', 'body', 'status', 'error']),
                'new_text' => $m->direction === 'in' ? MarketingInbox::newText($m->body) : null,
                'opened_at' => $m->opened_at?->toIso8601String(),
                'last_opened_at' => $m->last_opened_at?->toIso8601String(),
                'open_count' => $m->open_count,
                'clicked_at' => $m->clicked_at?->toIso8601String(),
                'click_count' => $m->click_count,
                'bounced' => $m->bounced_at !== null,
                'delivered' => $m->channel === 'email' && $m->status === 'sent' && $m->bounced_at === null && ($m->sent_at?->lte(now()->subMinutes(Outreach::DELIVERED_AFTER_MINUTES)) || $m->opened_at || $prospect->replied_at),
                'tracked' => $m->track_token !== null,
                'at' => ($m->received_at ?? $m->sent_at ?? $m->send_after ?? $m->created_at)?->toIso8601String(),
            ]),
            'statuses' => MarketingProspect::STATUSES,
            'smsReady' => $this->sms->ready(),
            'smsTexts' => $sms->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'en' => $this->outreach->render($t, $prospect)['body'], 'ur' => filled($t->body_ur) ? $this->outreach->render($t, $prospect, 'ur')['body'] : null]),
        ]);
    }

    /** One SMS from our phone, now. */
    public function text(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:480']]);
        $stop = match (true) {
            ! $prospect->mayContact() => 'This school asked not to be contacted, or signed up. Change the stage first.',
            ! $prospect->canSms() => 'Tick “They agreed to get SMS” under Edit first.',
            ! $this->sms->ready() => 'Connect your phone first: Marketing → Settings → SMS.',
            default => null,
        };
        if ($stop) {
            return back()->withErrors(['body' => $stop]);
        }
        $m = $this->outreach->text($prospect, $data['body'], $request->user());
        $this->toast($m->status === 'failed' ? 'Could not send: '.$m->error : 'SMS given to your phone.', $m->status === 'failed' ? 'error' : 'success');

        return back();
    }

    /** The text was opened in WhatsApp or the SMS app on this device: note it in the conversation. */
    public function opened(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['via' => ['required', Rule::in(['whatsapp', 'sms_app'])], 'body' => ['required', 'string', 'min:2', 'max:2000']]);
        abort_unless($prospect->sms_to && $prospect->mayContact(), 422);
        $this->outreach->noteOpened($prospect, $data['via'], $data['body'], $request->user());

        return back();
    }

    /** What the Super Admin saw in WhatsApp: a chat opened for this number, or not. */
    public function whatsapp(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['on' => ['present', 'nullable', 'boolean']]);
        abort_unless($prospect->sms_to !== null, 422, 'This school has no mobile number.');
        $prospect->forceFill(['whatsapp' => $data['on']])->save();

        return back();
    }

    public function reply(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:8000']]);
        abort_unless($prospect->canEmail(), 422, 'No emails go to this school.');
        $m = $this->outreach->reply($prospect, $data['body'], $request->user());
        $this->toast($m->status === 'sent' ? 'Reply sent.' : 'Could not send: '.$m->error, $m->status === 'sent' ? 'success' : 'error');

        return back();
    }

    public function cancel(MarketingMessage $message): RedirectResponse
    {
        abort_unless($message->status === 'queued', 422, 'Only messages that are still waiting can be cancelled.');
        $message->forceFill(['status' => 'cancelled', 'error' => 'Cancelled by '.auth()->user()->name.'.'])->save();
        $p = $message->prospect;
        if ($p->status === 'queued' && ! $p->messages()->where('status', 'queued')->exists()) {
            $p->forceFill(['status' => $p->last_contacted_at ? 'contacted' : 'new'])->save();
        }
        $this->toast('Cancelled.');

        return back();
    }

    /* ------------------------------------------------------------------ Templates & settings */

    public function saveTemplate(Request $request, ?MarketingTemplate $template = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(MarketingTemplate::KINDS))],
            'subject' => ['nullable', 'required_unless:kind,sms', 'string', 'max:200'],
            'body' => ['required', 'string', $request->input('kind') === 'sms' ? 'max:480' : 'max:3000'],
            'subject_ur' => ['nullable', 'string', 'max:200'],
            // Urdu letters fill an SMS sooner: 335 are 5 SMS.
            'body_ur' => ['nullable', 'string', $request->input('kind') === 'sms' ? 'max:335' : 'max:3000'],
            'is_default' => ['boolean'],
        ]);
        $template ??= new MarketingTemplate;
        $template->fill([...$data, 'subject' => $data['kind'] === 'sms' ? '' : $data['subject'], 'subject_ur' => $data['kind'] === 'sms' ? null : ($data['subject_ur'] ?? null)])->save();
        if ($template->is_default) {
            MarketingTemplate::query()->where('kind', $template->kind)->whereKeyNot($template->id)->update(['is_default' => false]);
        }
        $this->toast('Template saved.');

        return back();
    }

    public function deleteTemplate(MarketingTemplate $template): RedirectResponse
    {
        abort_if(MarketingTemplate::query()->where('kind', $template->kind)->count() <= 1, 422, 'Keep at least one template of each kind.');
        $template->delete();
        $this->toast('Template deleted.');

        return back();
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sender_name' => ['nullable', 'string', 'max:60'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:300'],
            'follow_up' => ['boolean'],
            'follow_up_days' => ['required', 'integer', 'min:1', 'max:30'],
            'send_from' => ['required', 'date_format:H:i'],
            'send_to' => ['required', 'date_format:H:i', 'after:send_from'],
            'read_replies' => ['boolean'],
            'style' => ['required', Rule::in(Outreach::STYLES)],
            'imap_host' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9.-]+$/i'],
            'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'sms_daily_limit' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
        ]);
        $this->outreach->saveSettings([...$data, 'sender_name' => trim((string) ($data['sender_name'] ?? '')), 'follow_up' => $request->boolean('follow_up'), 'read_replies' => $request->boolean('read_replies')]);
        $this->toast('Marketing settings saved.');

        return back();
    }

    public function checkInbox(): RedirectResponse
    {
        $r = $this->inbox->check();
        $this->toast($r['message'], $r['ok'] ? 'success' : 'error');

        return back();
    }

    /** @return array<string, mixed> */
    private function validateProspect(Request $request, ?MarketingProspect $p = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email'))) ?: null]);
        $mobile = PhoneNumber::normalize($request->input('phone'));

        return $request->validate([
            'school_name' => ['required', 'string', 'max:190'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:190', Rule::unique('marketing_prospects', 'email')->ignore($p?->id)],
            'phone' => ['nullable', 'string', 'max:40', function ($attribute, $value, $fail) use ($request, $mobile, $p) {
                if (! $mobile && ($request->input('email') === null || $request->boolean('sms_ok'))) {
                    $fail('Enter a Pakistani mobile number, like 0300-1234567.');
                } elseif ($mobile && $mobile !== $p?->sms_to && MarketingProspect::query()->where('sms_to', $mobile)->exists()) {
                    $fail('This number is already on the list.');
                }
            }],
            'sms_ok' => ['sometimes', 'boolean'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['email.unique' => 'This email is already on the list.', 'email.required_without' => 'Enter an email or a mobile number.']);
    }

    /** Finds the columns by their names in the first row (English, a few common words). @return array<string, int> */
    private function columns(array $header): array
    {
        $names = [
            'school_name' => ['school', 'school name', 'institution', 'institution name', 'academy', 'college', 'name of school'],
            'contact_name' => ['name', 'owner', 'principal', 'contact', 'contact name', 'contact person', 'owner name', 'principal name', 'person'],
            'email' => ['email', 'e mail', 'email address', 'e mail address', 'mail'],
            'phone' => ['phone', 'mobile', 'phone number', 'contact number', 'whatsapp', 'cell'],
            'city' => ['city', 'town', 'district', 'location'],
            'agreed' => ['agreed', 'sms', 'sms ok', 'allowed', 'permission'],
        ];
        $map = [];
        foreach ($header as $i => $h) {
            $h = Str::of($h)->lower()->replaceMatches('/[^a-z ]/', ' ')->squish()->toString();
            foreach ($names as $key => $words) {
                if (! isset($map[$key]) && in_array($h, $words, true)) {
                    $map[$key] = $i;
                }
            }
        }

        return $map;
    }
}
