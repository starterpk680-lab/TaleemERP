<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Modules\Marketing\MarketingInbox;
use App\Modules\Marketing\Outreach;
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

    public function __construct(private Outreach $outreach, private MarketingInbox $inbox, private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::FILTERS) ? (string) $request->query('status') : 'all';
        $search = trim((string) $request->query('search', ''));
        $items = MarketingProspect::query()
            ->when(self::FILTERS[$status], fn ($q, $in) => $q->whereIn('status', $in))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('school_name', 'like', "%{$search}%")->orWhere('contact_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")))
            ->orderByDesc('unread_replies')->orderByRaw("FIELD(status, 'replied', 'interested', 'contacted', 'queued', 'new') desc")->latest('id')
            ->paginate(25)->withQueryString()
            ->through(fn (MarketingProspect $p) => [
                ...$p->only(['id', 'school_name', 'contact_name', 'email', 'phone', 'city', 'status', 'notes', 'unread_replies', 'followed_up']),
                'last_contacted_at' => $p->last_contacted_at?->toIso8601String(),
                'opened_at' => $p->opened_at?->toIso8601String(),
                'clicked_at' => $p->clicked_at?->toIso8601String(),
                'replied_at' => $p->replied_at?->toIso8601String(),
                'follow_up_at' => $p->follow_up_at?->toIso8601String(),
            ]);
        $counts = MarketingProspect::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('admin/marketing/index', [
            'items' => $items,
            'filters' => ['status' => $status, 'search' => $search],
            'statuses' => MarketingProspect::STATUSES,
            'counts' => [
                ...collect(self::FILTERS)->map(fn ($in) => $in === null ? $counts->sum() : collect($in)->sum(fn ($s) => (int) ($counts[$s] ?? 0)))->all(),
                'unread' => (int) MarketingProspect::query()->sum('unread_replies'),
            ],
            'templates' => MarketingTemplate::query()->orderBy('kind')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'kind', 'subject', 'body', 'is_default']),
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
                'mail_password_set' => filled(config('mail.mailers.smtp.password')),
            ],
            'stats' => $this->outreach->stats(),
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

    /** CSV or Excel: school, name (owner/principal), email, phone, city. Duplicates and bad emails are skipped. */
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
                        if (! isset($map['email'], $map['school_name'])) {
                            $reader->close();

                            return back()->withErrors(['file' => 'The first row must name the columns: school, name, email, phone, city (school and email are needed).']);
                        }

                        continue;
                    }
                    if ($added + $skipped >= 5000) {
                        break 2;
                    }
                    $get = fn (string $k) => isset($map[$k]) ? ($cells[$map[$k]] ?? '') : '';
                    $email = Str::lower($get('email'));
                    if ($get('school_name') === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || MarketingProspect::query()->where('email', $email)->exists()) {
                        $skipped++;

                        continue;
                    }
                    $p = MarketingProspect::query()->create([
                        'school_name' => Str::limit($get('school_name'), 185, ''), 'contact_name' => Str::limit($get('contact_name'), 115, '') ?: null,
                        'email' => $email, 'phone' => Str::limit($get('phone'), 38, '') ?: null, 'city' => Str::limit($get('city'), 78, '') ?: null, 'status' => 'new',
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
        $this->toast("{$added} school".($added === 1 ? '' : 's').' added'.($skipped ? ", {$skipped} skipped (missing school or email, invalid email, or already on the list)." : '.'));

        return back();
    }

    /* ------------------------------------------------------------------ Sending */

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
            'template_id' => ['required', Rule::exists('marketing_templates', 'id')->where('kind', 'intro')],
        ]);
        $template = MarketingTemplate::query()->findOrFail($data['template_id']);
        $r = $this->outreach->queueIntro(MarketingProspect::query()->whereIn('id', $data['ids'])->orderBy('id')->get(), $template, $request->user());
        $this->audit->log('marketing.queued', null, "Queued {$r['queued']} introduction emails ({$template->name})", userId: $request->user()->id);
        $limit = (int) $this->outreach->settings()['daily_limit'];
        $this->toast($r['queued']
            ? "{$r['queued']} email".($r['queued'] === 1 ? '' : 's')." will go out a few minutes apart (up to {$limit} a day, working hours).".($r['skipped'] ? " {$r['skipped']} already contacted, skipped." : '')
            : 'Nothing to send: the selected schools were already contacted.', $r['queued'] ? 'success' : 'warning');

        return back();
    }

    public function show(MarketingProspect $prospect): Response
    {
        $prospect->forceFill(['unread_replies' => 0])->saveQuietly();

        return Inertia::render('admin/marketing/show', [
            'prospect' => [
                ...$prospect->only(['id', 'school_name', 'contact_name', 'email', 'phone', 'city', 'status', 'notes', 'followed_up']),
                'follow_up_at' => $prospect->follow_up_at?->toIso8601String(),
                'can_email' => $prospect->canEmail(),
                'unsubscribe_url' => $this->outreach->unsubscribeUrl($prospect),
            ],
            'messages' => $prospect->messages()->orderBy('id')->get()->map(fn (MarketingMessage $m) => [
                ...$m->only(['id', 'direction', 'kind', 'subject', 'body', 'status', 'error']),
                'new_text' => $m->direction === 'in' ? MarketingInbox::newText($m->body) : null,
                'opened_at' => $m->opened_at?->toIso8601String(),
                'last_opened_at' => $m->last_opened_at?->toIso8601String(),
                'open_count' => $m->open_count,
                'clicked_at' => $m->clicked_at?->toIso8601String(),
                'click_count' => $m->click_count,
                'bounced' => $m->bounced_at !== null,
                'delivered' => $m->status === 'sent' && $m->bounced_at === null && ($m->sent_at?->lte(now()->subMinutes(Outreach::DELIVERED_AFTER_MINUTES)) || $m->opened_at || $prospect->replied_at),
                'tracked' => $m->track_token !== null,
                'at' => ($m->received_at ?? $m->sent_at ?? $m->send_after ?? $m->created_at)?->toIso8601String(),
            ]),
            'statuses' => MarketingProspect::STATUSES,
        ]);
    }

    public function reply(Request $request, MarketingProspect $prospect): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:8000']]);
        $m = $this->outreach->reply($prospect, $data['body'], $request->user());
        $this->toast($m->status === 'sent' ? 'Reply sent.' : 'Could not send: '.$m->error, $m->status === 'sent' ? 'success' : 'error');

        return back();
    }

    public function cancel(MarketingMessage $message): RedirectResponse
    {
        abort_unless($message->status === 'queued', 422, 'Only emails that are still waiting can be cancelled.');
        $message->forceFill(['status' => 'cancelled', 'error' => 'Cancelled by '.auth()->user()->name.'.'])->save();
        $p = $message->prospect;
        if ($p->status === 'queued' && ! $p->messages()->where('status', 'queued')->exists()) {
            $p->forceFill(['status' => $p->last_contacted_at ? 'contacted' : 'new'])->save();
        }
        $this->toast('Email cancelled.');

        return back();
    }

    /* ------------------------------------------------------------------ Templates & settings */

    public function saveTemplate(Request $request, ?MarketingTemplate $template = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(MarketingTemplate::KINDS))],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:3000'],
            'is_default' => ['boolean'],
        ]);
        $template ??= new MarketingTemplate;
        $template->fill($data)->save();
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
            'track' => ['boolean'],
            'imap_host' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9.-]+$/i'],
            'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
        ]);
        $this->outreach->saveSettings([...$data, 'sender_name' => trim((string) ($data['sender_name'] ?? '')), 'follow_up' => $request->boolean('follow_up'), 'read_replies' => $request->boolean('read_replies'), 'track' => $request->boolean('track')]);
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
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate([
            'school_name' => ['required', 'string', 'max:190'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('marketing_prospects', 'email')->ignore($p?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['email.unique' => 'This email is already on the list.']);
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
