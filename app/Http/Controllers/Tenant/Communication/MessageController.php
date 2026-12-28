<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageTemplate;
use App\Models\Students\Student;
use App\Modules\Communication\AudienceResolver;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsPace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Compose (bulk), single messages and the outbox. */
class MessageController extends Controller
{
    public function __construct(private MessagingService $messaging, private AudienceResolver $audience) {}

    public function compose(Request $request): Response|JsonResponse
    {
        MessageTemplate::ensureDefaults();
        $sms = $this->messaging->activeSms();

        return $this->respondPage($request, 'tenant/communication/compose', [
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])]),
            'templates' => MessageTemplate::query()->orderByRaw('`key` is null')->orderBy('name')->get(['id', 'key', 'name', 'body_en', 'body_ur']),
            'placeholders' => TemplateController::PLACEHOLDERS,
            'sms' => $sms ? ['name' => $sms->name, 'cost' => $sms->cost_per_sms] : null,
            'hasFees' => $request->user()->institution->hasModule('fees'),
            'preset' => ['type' => $request->query('audience'), 'template' => $request->query('template')],
        ]);
    }

    /** Count, SMS parts, estimated cost and sample messages (JSON). */
    public function preview(Request $request): JsonResponse
    {
        ['audience' => $a, 'body' => $body] = $this->validated($request);
        $rows = $this->audience->resolve($a);
        $rendered = $rows->map(fn ($r) => MessagingService::render($body, $r['vars']));
        $parts = $rendered->sum(fn ($b) => MessagingService::segments($b));
        $sms = $this->messaging->activeSms();

        return response()->json([
            'count' => $rows->count(),
            'parts' => $parts,
            'cost' => $sms ? round($parts * $sms->cost_per_sms, 2) : null,
            'slow' => SmsPace::warning($sms, $rows->count(), (int) $parts),
            'samples' => $rows->take(3)->values()->map(fn ($r, $i) => ['to' => PhoneNumber::display($r['to']), 'name' => $r['name'], 'body' => $rendered[$i], 'parts' => MessagingService::segments($rendered[$i])]),
            'unknown' => array_values(array_unique(array_filter(preg_match_all('/\{[a-z_]+\}/', $body, $m) ? $m[0] : [], fn ($p) => ! in_array($p, TemplateController::PLACEHOLDERS, true)))),
        ]);
    }

    public function send(Request $request): RedirectResponse|JsonResponse
    {
        ['audience' => $a, 'body' => $body, 'channel' => $channel, 'title' => $title] = $this->validated($request, true);
        $rows = $this->audience->resolve($a);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['audience' => 'Nobody matches this audience (or no one has a mobile number).']);
        }
        if ($rows->count() > 5000) {
            throw ValidationException::withMessages(['audience' => 'Send to at most 5,000 people at a time. Choose fewer classes.']);
        }
        $batch = $this->messaging->queue($title ?: mb_substr($body, 0, 60), $channel, $rows->map(fn ($r) => $r + ['body' => MessagingService::render($body, $r['vars'])])->values()->all(), $request->user(), 'bulk', collect($a)->except('numbers')->all());
        $message = $channel === 'sms' ? "{$batch->total} SMS queued. ".(($slow = $this->slow()) ? $slow.'.' : 'They go out within a minute or two.') : "{$batch->total} WhatsApp messages ready. Open each one to send it from your phone or WhatsApp Web.";

        return $this->respondDone($request, $message, ['batch' => $batch->id], redirect()->route('tenant.communication.outbox.show', ['institution' => $request->user()->institution->slug, 'batch' => $batch->id]));
    }

    /** One message to one number (e.g. from a student profile or fee screen). */
    public function single(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:20'], 'body' => ['required', 'string', 'max:1000'], 'student_id' => ['nullable', 'integer'], 'channel' => ['required', Rule::in(['sms', 'whatsapp'])]]);
        $to = PhoneNumber::normalize($data['to']);
        if (! $to) {
            return back()->withErrors(['to' => 'Enter a valid Pakistani mobile number.']);
        }
        $student = isset($data['student_id']) ? Student::query()->withoutGlobalScope('branch')->find($data['student_id']) : null;
        $batch = $this->messaging->queue('Message to '.PhoneNumber::display($to), $data['channel'], [['to' => $to, 'name' => $student?->primaryGuardian()?->name, 'type' => $student ? 'guardian' : 'custom', 'student_id' => $student?->id, 'body' => $data['body']]], $request->user(), 'single');
        if ($data['channel'] === 'whatsapp') {
            $batch->messages()->update(['status' => 'manual', 'sent_at' => now()]);
            $batch->refreshCounts();
        }
        $this->toast($data['channel'] === 'sms' ? 'SMS queued.' : 'Logged as sent through WhatsApp.');

        return back();
    }

    public function outbox(Request $request): Response
    {
        $q = MessageBatch::query()->with('creator:id,name')->latest('id');
        if ($s = $request->query('source')) {
            $q->where('source', $s);
        }

        return Inertia::render('tenant/communication/outbox', [
            'batches' => $q->paginate(25)->withQueryString()->through(fn (MessageBatch $b) => [
                'id' => $b->id, 'title' => $b->title, 'channel' => $b->channel, 'source' => $b->source, 'total' => $b->total, 'sent' => $b->sent, 'failed' => $b->failed,
                'parts' => $b->segments, 'cost' => $b->estimated_cost, 'status' => $b->status, 'by' => $b->creator?->name, 'created_at' => $b->created_at?->toIso8601String(),
            ]),
            'filters' => ['source' => $request->query('source')],
        ]);
    }

    public function batch(Request $request, MessageBatch $batch): Response
    {
        $q = $batch->messages()->orderBy('id');
        if ($st = $request->query('status')) {
            $q->where('status', $st);
        }
        $counts = $batch->messages()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('tenant/communication/batch', [
            'batch' => ['id' => $batch->id, 'title' => $batch->title, 'channel' => $batch->channel, 'source' => $batch->source, 'total' => $batch->total, 'parts' => $batch->segments, 'cost' => $batch->estimated_cost, 'status' => $batch->status, 'created_at' => $batch->created_at?->toIso8601String(), 'by' => $batch->creator?->name],
            'counts' => $counts,
            'messages' => $q->paginate(50)->withQueryString()->through(fn (Message $m) => [
                'id' => $m->id, 'to' => PhoneNumber::display($m->to), 'name' => $m->recipient_name, 'body' => $m->body, 'parts' => $m->segments, 'status' => $m->status, 'error' => $m->error,
                'sent_at' => $m->sent_at?->toIso8601String(), 'delivered_at' => $m->delivered_at?->toIso8601String(), 'wa' => $m->channel === 'whatsapp' ? MessagingService::waLink($m->to, $m->body) : null,
            ]),
            'filters' => ['status' => $request->query('status')],
            'slow' => $batch->channel === 'sms' && $counts->has('queued') ? $this->slow() : null,
            'slowWhy' => $batch->channel === 'sms' && $counts->has('queued') && ($sms = $this->messaging->activeSms()) ? SmsPace::why($sms) : null,
            'canRetry' => $batch->channel === 'sms' && $this->messaging->retryable($batch)->exists() && $this->messaging->activeSms() !== null,
        ]);
    }

    public function retry(MessageBatch $batch): RedirectResponse
    {
        $n = $this->messaging->retry($batch);
        $this->toast($n ? "{$n} failed ".str('message')->plural($n).' queued again.' : 'Nothing to retry.');

        return back();
    }

    /** WhatsApp click-to-send: the user opened the chat (we cannot know if they pressed Send). */
    public function opened(Message $message): JsonResponse
    {
        abort_unless($message->channel === 'whatsapp', 404);
        if ($message->status === 'queued') {
            $message->forceFill(['status' => 'manual', 'sent_at' => now()])->save();
            $message->batch?->refreshCounts();
        }

        return response()->json(['ok' => true]);
    }

    private function slow(): ?string
    {
        return ($sms = $this->messaging->activeSms()) ? SmsPace::text($sms) : null;
    }

    private function validated(Request $request, bool $sending = false): array
    {
        $data = $request->validate([
            'audience' => ['required', 'array'],
            'audience.type' => ['required', Rule::in(['parents', 'defaulters', 'staff', 'custom'])],
            'audience.class_ids' => ['array'], 'audience.class_ids.*' => ['integer'],
            'audience.section_ids' => ['array'], 'audience.section_ids.*' => ['integer'],
            'audience.min_due' => ['nullable', 'numeric', 'min:0'],
            'audience.overdue_only' => ['boolean'],
            'audience.teachers_only' => ['boolean'],
            'audience.one_per_phone' => ['boolean'],
            'audience.numbers' => ['nullable', 'string', 'max:20000'],
            'body' => ['required', 'string', 'max:1000'],
            'channel' => [$sending ? 'required' : 'nullable', Rule::in(['sms', 'whatsapp'])],
            'title' => ['nullable', 'string', 'max:150'],
        ]);
        if ($data['audience']['type'] === 'defaulters' && ! $request->user()->institution->hasModule('fees')) {
            abort(403, 'Fees module is not enabled.');
        }

        return $data + ['channel' => $data['channel'] ?? 'sms', 'title' => $data['title'] ?? null];
    }
}
