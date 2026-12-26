<?php

namespace App\Http\Controllers\Tenant\Extras;

use App\Core\Files\FileStorage;
use App\Core\Records\RecordLock;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Extras\DiaryEntry;
use App\Models\User;
use App\Modules\Diary\DiaryService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Daily diary / classwork on the website (teachers and admins). The app uses the same service. */
class DiaryController extends Controller
{
    public function __construct(private TenantContext $tenant, private DiaryService $diary) {}

    public function index(Request $request): Response
    {
        $u = $request->user();
        $session = AcademicSession::current();
        $mine = $this->diary->classIdsFor($u, $session);
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->with('sections:id,class_id,name')->get(['id', 'name']);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : null;

        $q = DiaryEntry::query()->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'author:id,name'])
            ->when($session, fn ($x) => $x->where('session_id', $session->id))
            ->when($mine !== null, fn ($x) => $x->where(fn ($y) => $y->whereIn('class_id', $mine)->orWhere('created_by', $u->id)))
            ->when($request->integer('class'), fn ($x, $c) => $x->where('class_id', $c))
            ->when($date, fn ($x) => $x->whereDate('entry_date', $date))
            ->orderByDesc('entry_date')->orderByDesc('id');

        return Inertia::render('tenant/diary/index', [
            'entries' => $q->paginate(30)->withQueryString()->through(fn (DiaryEntry $d) => [
                'id' => $d->id, 'class_id' => $d->class_id, 'section_id' => $d->section_id, 'subject_id' => $d->subject_id,
                'class' => $d->schoolClass?->name, 'section' => $d->section?->name, 'subject' => $d->subject?->name,
                'date' => $d->entry_date->toDateString(), 'title' => $d->title, 'body' => $d->body, 'status' => $d->status,
                'publish_at' => $d->publish_at?->toIso8601String(), 'author' => $d->author?->name,
                'attachments' => $this->diary->files($d->attachments ?? []), 'can_manage' => $this->diary->canManage($u, $d), 'locked' => app(RecordLock::class)->isLocked('diary', $d->published_at),
            ]),
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])]),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['class' => $request->integer('class') ?: null, 'date' => $date],
            'today' => LocalDate::today()->toDateString(),
            'can' => ['create' => $u->is_owner || $u->hasPermission('diary.create'), 'delete' => $u->is_owner || $u->hasPermission('diary.delete'), 'override' => app(RecordLock::class)->canOverride($u, 'diary')],
            'lockMode' => app(RecordLock::class)->mode('diary'),
            'hasSession' => (bool) $session,
        ]);
    }

    public function store(Request $request, FileStorage $files, PlanLimits $limits): RedirectResponse|JsonResponse
    {
        $session = AcademicSession::current();
        if (! $session) {
            return back()->withErrors(['class_id' => 'Create the current academic session first.']);
        }
        $data = $this->validated($request);
        $this->assertClass($request->user(), $data['class_id'], $data['section_id'] ?? null, $session);
        $uuids = [];
        foreach ((array) $request->file('files', []) as $f) {
            $limits->assertCanStore($this->tenant->require(), $f->getSize(), 'files');
            $uuids[] = $files->store($f, 'document', 'files')->uuid;
        }
        $entry = DiaryEntry::query()->create(collect($data)->except(['files', 'publish'])->all() + ['session_id' => $session->id, 'attachments' => $uuids, 'created_by' => $request->user()->id]);

        return $this->respondDone($request, $this->afterSave($entry), ['entry' => $this->apiRow($request, $entry->fresh())], status: 201);
    }

    public function update(Request $request, DiaryEntry $entry): RedirectResponse|JsonResponse
    {
        abort_unless($this->diary->canManage($request->user(), $entry), 403);
        app(RecordLock::class)->guard('diary', $entry->published_at, $request->user(), $request->input('reason'), $entry, '“'.($entry->title ?: 'Diary of '.$entry->entry_date->toDateString()).'” edited');
        $data = $this->validated($request, true);
        $this->assertClass($request->user(), $data['class_id'], $data['section_id'] ?? null, AcademicSession::current());
        $wasPublished = $entry->status === DiaryEntry::PUBLISHED;
        $entry->update(collect($data)->except('publish')->all());
        // An edit to something parents already saw does not notify them again.
        $message = $wasPublished && $entry->status === DiaryEntry::PUBLISHED ? 'Diary entry updated.' : $this->afterSave($entry);

        return $this->respondDone($request, $message, ['entry' => $this->apiRow($request, $entry->fresh())]);
    }

    /** One entry as the teacher app shows it. */
    public function apiRow(Request $request, DiaryEntry $d): array
    {
        $d->loadMissing(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'author:id,name']);

        return [
            'id' => $d->id, 'class_id' => $d->class_id, 'section_id' => $d->section_id, 'subject_id' => $d->subject_id,
            'class' => $d->schoolClass?->name, 'section' => $d->section?->name, 'subject' => $d->subject?->name,
            'date' => $d->entry_date->toDateString(), 'title' => $d->title, 'body' => $d->body, 'status' => $d->status,
            'publish_at' => $d->publish_at?->toIso8601String(), 'author' => $d->author?->name,
            'attachments' => $this->diary->files($d->attachments ?? [], $request->expectsJson() ? 'api.v1.files.show' : 'files.show'),
            'can_manage' => $this->diary->canManage($request->user(), $d), 'locked' => app(RecordLock::class)->isLocked('diary', $d->published_at),
        ];
    }

    public function destroy(Request $request, DiaryEntry $entry): RedirectResponse|JsonResponse
    {
        abort_unless($this->diary->canManage($request->user(), $entry), 403);
        app(RecordLock::class)->guard('diary', $entry->published_at, $request->user(), $request->input('reason'), $entry, '“'.($entry->title ?: 'Diary of '.$entry->entry_date->toDateString()).'” deleted');
        $entry->delete();

        return $this->respondDone($request, 'Diary entry removed.');
    }

    private function afterSave(DiaryEntry $entry): string
    {
        return match ($entry->status) {
            DiaryEntry::DRAFT => 'Saved as a draft. Parents do not see it yet.',
            DiaryEntry::SCHEDULED => 'Scheduled for '.$entry->publish_at?->timezone(config('taleem.timezone'))->format('d M, h:i A').'.',
            default => (fn ($n) => 'Diary published.'.($n ? " {$n} students/parents notified." : ''))($this->diary->publish($entry)),
        };
    }

    private function assertClass(User $u, int $classId, ?int $sectionId, ?AcademicSession $session): void
    {
        abort_unless(SchoolClass::query()->whereKey($classId)->exists(), 404);
        if ($sectionId && ! Section::query()->whereKey($sectionId)->where('class_id', $classId)->exists()) {
            throw ValidationException::withMessages(['section_id' => 'This section is not in the chosen class.']);
        }
        $mine = $this->diary->classIdsFor($u, $session);
        if ($mine !== null && ! $mine->contains($classId)) {
            throw ValidationException::withMessages(['class_id' => 'You can write the diary only for classes you teach.']);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $update = false): array
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', TenantRules::exists('classes')],
            'section_id' => ['nullable', 'integer', TenantRules::exists('sections')],
            'subject_id' => ['nullable', 'integer', TenantRules::exists('subjects')],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'title' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::in([DiaryEntry::DRAFT, DiaryEntry::SCHEDULED, DiaryEntry::PUBLISHED])],
            'publish_at' => ['required_if:status,scheduled', 'nullable', 'date'],
            'files' => [$update ? 'prohibited' : 'nullable', 'array', 'max:3'], 'files.*' => ['file', 'max:5120'],
        ], ['body.required' => 'Write what was done in class or the work for today.', 'publish_at.required_if' => 'Choose when to publish it.']);

        if ($data['status'] === DiaryEntry::SCHEDULED) {
            $at = CarbonImmutable::parse($data['publish_at'], config('taleem.timezone'))->utc();
            if ($at->lte(now()->addMinute())) {
                throw ValidationException::withMessages(['publish_at' => 'Choose a time in the future, or publish now.']);
            }
            $data['publish_at'] = $at;
        } else {
            $data['publish_at'] = null;
        }

        return $data;
    }
}
