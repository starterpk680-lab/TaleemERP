<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Core\Files\FileStorage;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Communication\MessageTemplate;
use App\Models\Communication\Notice;
use App\Modules\Communication\AudienceResolver;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\NotificationService;
use App\Modules\Communication\SmsPace;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Notices & announcements: notice board for staff, in-app notifications, optional SMS to parents. */
class NoticeController extends Controller
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch, private NotificationService $notifications) {}

    public function index(Request $request): Response
    {
        $u = $request->user();
        $manage = $u->is_owner || $u->hasAnyPermission(['notices.create', 'notices.edit', 'notices.delete']);
        $q = Notice::query()->forBranch($this->branch->id())->with(['attachment:id,uuid,original_name', 'author:id,name'])
            ->when(! $manage, fn ($x) => $x->live())
            ->orderByDesc('is_pinned')->orderByDesc('publish_on')->orderByDesc('id');
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']);
        $today = LocalDate::today()->toDateString();

        return Inertia::render('tenant/communication/notices', [
            'notices' => $q->paginate(20)->through(fn (Notice $n) => [
                'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'audience' => $n->audience, 'audience_label' => Notice::AUDIENCES[$n->audience] ?? $n->audience,
                'class_ids' => $n->class_ids ?? [], 'classes' => $classes->whereIn('id', $n->class_ids ?? [])->pluck('name')->values(), 'is_pinned' => $n->is_pinned, 'is_urgent' => (bool) $n->is_urgent,
                'publish_on' => $n->publish_on->toDateString(), 'expires_on' => $n->expires_on?->toDateString(), 'all_branches' => $n->branch_id === null,
                'state' => $n->publish_on->toDateString() > $today ? 'scheduled' : ($n->expires_on && $n->expires_on->toDateString() < $today ? 'expired' : 'live'),
                'attachment' => $n->attachment ? ['name' => $n->attachment->original_name, 'url' => route('files.show', ['uuid' => $n->attachment->uuid])] : null,
                'author' => $n->author?->name, 'notified' => $n->notified,
            ]),
            'classes' => $classes,
            'audiences' => Notice::AUDIENCES,
            'today' => $today,
            'smsStart' => self::smsStart(),
            'smsReady' => $this->tenant->require()->hasModule('communication') && app(MessagingService::class)->activeSms() !== null && ($u->is_owner || $u->hasPermission('messages.bulk')),
            'multiBranch' => $this->tenant->require()->branches()->count() > 1,
            'can' => ['create' => $u->is_owner || $u->hasPermission('notices.create'), 'edit' => $u->is_owner || $u->hasPermission('notices.edit'), 'delete' => $u->is_owner || $u->hasPermission('notices.delete')],
        ]);
    }

    public function store(Request $request, FileStorage $files, PlanLimits $limits): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request);
        $notice = new Notice($this->fields($data) + ['created_by' => $request->user()->id]);
        if ($request->hasFile('attachment')) {
            $limits->assertCanStore($this->tenant->require(), $request->file('attachment')->getSize(), 'attachment');
            $notice->attachment_id = $files->store($request->file('attachment'), 'document', 'attachment')->id;
        }
        $notice->save();
        $msg = 'Notice posted.';
        if ($notice->publish_on->toDateString() <= LocalDate::today()->toDateString()) {
            $n = $this->notifyNow($notice, $request->user()->id);
            $msg .= $n ? " {$n} ".str('person')->plural($n).' notified in the app.' : '';
        } else {
            $msg = 'Notice scheduled for '.$notice->publish_on->format('d M Y').'. People are notified on that day.';
        }
        if (! empty($data['send_sms'])) {
            $msg .= ' '.$this->sms($notice, $request);
        }

        return $this->respondDone($request, trim($msg), ['notice' => ['id' => $notice->id]], status: 201);
    }

    public function update(Request $request, Notice $notice): RedirectResponse|JsonResponse
    {
        $this->authorizeBranch($notice);
        $data = $this->validated($request, $notice);
        $notice->fill($this->fields($data))->save();
        if (! $notice->notified_at && $notice->publish_on->toDateString() <= LocalDate::today()->toDateString()) {
            $this->notifyNow($notice, $request->user()->id);
        }

        return $this->respondDone($request, 'Notice updated.', ['notice' => ['id' => $notice->id]]);
    }

    public function destroy(Request $request, Notice $notice): RedirectResponse|JsonResponse
    {
        $this->authorizeBranch($notice);
        $notice->delete();

        return $this->respondDone($request, 'Notice removed.');
    }

    /** Called by the daily schedule for notices whose publish date has come. */
    public function notifyNow(Notice $notice, ?int $exceptUserId = null): int
    {
        $ids = $this->notifications->noticeAudience($notice);
        $url = $notice->audience === 'staff' ? route('tenant.notices.index', ['institution' => $this->tenant->require()->slug]) : route('tenant.portal', ['institution' => $this->tenant->require()->slug]);
        $n = $this->notifications->notify($ids, 'notice', $notice->title, mb_substr(strip_tags($notice->body), 0, 200), $url, $exceptUserId, urgent: (bool) $notice->is_urgent);
        $notice->forceFill(['notified' => $n, 'notified_at' => now()])->save();

        return $n;
    }

    /** What comes before the title in the SMS. */
    private static function smsStart(): string
    {
        return MessageTemplate::forKey('general')?->body_en ?: 'Dear {guardian_name}, {school_name}: ';
    }

    private function sms(Notice $notice, Request $request): string
    {
        $u = $request->user();
        if (! ($u->is_owner || $u->hasPermission('messages.bulk')) || ! in_array($notice->audience, ['everyone', 'parents', 'classes'], true)) {
            return '';
        }
        $tpl = self::smsStart().$notice->title;
        try {
            $rows = app(AudienceResolver::class)->resolve(['type' => 'parents', 'class_ids' => $notice->audience === 'classes' ? ($notice->class_ids ?? []) : [], 'one_per_phone' => true]);
            if ($rows->isEmpty()) {
                return 'No parent mobile numbers to text.';
            }
            $batch = app(MessagingService::class)->queue('Notice: '.$notice->title, 'sms', $rows->map(fn ($r) => $r + ['body' => MessagingService::render($tpl, $r['vars'])])->values()->all(), $u, 'notice');

            $slow = ($p = app(MessagingService::class)->activeSms()) ? SmsPace::text($p) : null;

            return "SMS queued to {$batch->total} parents.".($slow ? " {$slow}." : '');
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first() ?? '';
        }
    }

    private function authorizeBranch(Notice $n): void
    {
        abort_if($n->branch_id !== null && $this->branch->id() !== null && $n->branch_id !== $this->branch->id(), 404);
    }

    private function fields(array $d): array
    {
        return [
            'branch_id' => ! empty($d['all_branches']) ? null : $this->branch->id(), 'title' => $d['title'], 'body' => $d['body'], 'audience' => $d['audience'],
            'class_ids' => $d['audience'] === 'classes' ? array_values(array_map('intval', $d['class_ids'] ?? [])) : null,
            'is_pinned' => (bool) ($d['is_pinned'] ?? false), 'is_urgent' => (bool) ($d['is_urgent'] ?? false), 'publish_on' => $d['publish_on'], 'expires_on' => $d['expires_on'] ?? null,
        ];
    }

    private function validated(Request $request, ?Notice $n = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::in(array_keys(Notice::AUDIENCES))],
            'class_ids' => ['required_if:audience,classes', 'array'], 'class_ids.*' => ['integer', TenantRules::exists('classes')],
            'is_pinned' => ['boolean'],
            'is_urgent' => ['boolean'],
            'all_branches' => ['boolean'],
            'publish_on' => ['required', 'date_format:Y-m-d'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:publish_on'],
            'attachment' => [$n ? 'prohibited' : 'nullable', 'file', 'max:5120'],
            'send_sms' => ['boolean'],
        ]);
    }
}
