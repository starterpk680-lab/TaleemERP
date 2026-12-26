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
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Extras\HomeworkSubmission;
use App\Models\StoredFile;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use App\Modules\Homework\SubmissionService;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Homework / diary: teachers set work for their classes and tick who did it. */
class HomeworkController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    private function all(User $u): bool
    {
        return $u->is_owner || $u->hasPermission('homework.all');
    }

    /** Class ids a teacher teaches (class teacher or subject teacher); null = all. */
    public function myClassIds(User $u, ?AcademicSession $session): ?Collection
    {
        if ($this->all($u)) {
            return null;
        }
        $emp = $u->employee?->id;
        if (! $emp) {
            return collect();
        }
        $own = Section::query()->where('class_teacher_id', $emp)->pluck('class_id');
        $taught = $session ? DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $session->id)->where('teacher_id', $emp)->pluck('class_id') : collect();

        return $own->merge($taught)->unique()->values();
    }

    public function canManage(User $u, Homework $h): bool
    {
        return $this->all($u) || $h->created_by === $u->id;
    }

    public function index(Request $request): Response
    {
        $u = $request->user();
        $session = AcademicSession::current();
        $mine = $this->myClassIds($u, $session);
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->with('sections:id,class_id,name')->get(['id', 'name']);
        $from = $request->query('from') ?: LocalDate::today()->subDays(14)->toDateString();
        $q = Homework::query()->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'author:id,name'])->withCount(['checks as done_count' => fn ($x) => $x->whereIn('status', ['done', 'late']), 'submissions as waiting_count' => fn ($x) => $x->whereIn('status', [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED])])
            ->where('due_on', '>=', $from)
            ->when($mine !== null, fn ($x) => $x->where(fn ($y) => $y->whereIn('class_id', $mine)->orWhere('created_by', $u->id)))
            ->when($request->integer('class'), fn ($x, $c) => $x->where('class_id', $c))
            ->orderBy('due_on')->orderBy('id');

        return Inertia::render('tenant/homework/index', [
            'homework' => $q->paginate(30)->withQueryString()->through(fn (Homework $h) => [
                'id' => $h->id, 'title' => $h->title, 'description' => $h->description, 'class_id' => $h->class_id, 'section_id' => $h->section_id, 'subject_id' => $h->subject_id,
                'class' => $h->schoolClass?->name, 'section' => $h->section?->name, 'subject' => $h->subject?->name,
                'assigned_on' => $h->assigned_on->toDateString(), 'due_on' => $h->due_on->toDateString(), 'author' => $h->author?->name, 'done' => $h->done_count, 'waiting' => $h->waiting_count,
                'submission_type' => $h->submission_type ?: 'none', 'allow_resubmit' => (bool) $h->allow_resubmit,
                'attachments' => $this->files($h->attachments ?? []), 'can_manage' => $this->canManage($u, $h), 'locked' => app(RecordLock::class)->isLocked('homework', $h->created_at),
            ]),
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])]),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'name']),
            'submissionTypes' => collect(Homework::SUBMISSION_TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'filters' => ['class' => $request->integer('class') ?: null, 'from' => $from],
            'today' => LocalDate::today()->toDateString(),
            'can' => ['create' => $u->is_owner || $u->hasPermission('homework.create'), 'delete' => $u->is_owner || $u->hasPermission('homework.delete'), 'override' => app(RecordLock::class)->canOverride($u, 'homework')],
            'lockMode' => app(RecordLock::class)->mode('homework'),
            'hasSession' => (bool) $session,
        ]);
    }

    public function store(Request $request, FileStorage $files, PlanLimits $limits, NotificationService $notifications): RedirectResponse|JsonResponse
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
        $data['submission_type'] ??= 'none';
        $data['allow_resubmit'] = (bool) ($data['allow_resubmit'] ?? true);
        $h = Homework::query()->create(collect($data)->except('files')->all() + ['session_id' => $session->id, 'attachments' => $uuids, 'created_by' => $request->user()->id]);
        $n = $notifications->notify($notifications->portalUserIds(null, [$h->class_id], true, true), 'homework', 'Homework: '.$h->title, 'Due '.$h->due_on->format('d M').' · '.($h->subject?->name ?? $h->schoolClass?->name), route('tenant.portal', ['institution' => $this->tenant->require()->slug]));

        return $this->respondDone($request, 'Homework set.'.($n ? " {$n} students/parents notified in the app." : ''), ['homework' => ['id' => $h->id]], status: 201);
    }

    public function update(Request $request, Homework $homework): RedirectResponse|JsonResponse
    {
        abort_unless($this->canManage($request->user(), $homework), 403);
        app(RecordLock::class)->guard('homework', $homework->created_at, $request->user(), $request->input('reason'), $homework, "“{$homework->title}” edited");
        $data = $this->validated($request, true);
        $this->assertClass($request->user(), $data['class_id'], $data['section_id'] ?? null, AcademicSession::current());
        $data['submission_type'] ??= $homework->submission_type;
        $data['allow_resubmit'] = array_key_exists('allow_resubmit', $data) && $data['allow_resubmit'] !== null ? (bool) $data['allow_resubmit'] : $homework->allow_resubmit;
        $homework->update($data);

        return $this->respondDone($request, 'Homework updated.', ['homework' => ['id' => $homework->id]]);
    }

    public function destroy(Request $request, Homework $homework): RedirectResponse|JsonResponse
    {
        abort_unless($this->canManage($request->user(), $homework), 403);
        app(RecordLock::class)->guard('homework', $homework->created_at, $request->user(), $request->input('reason'), $homework, "“{$homework->title}” deleted");
        $homework->delete();

        return $this->respondDone($request, 'Homework removed.');
    }

    /** Who did it: roster with done / late / not done. */
    public function check(Request $request, Homework $homework, SubmissionService $submissions): Response
    {
        return Inertia::render('tenant/homework/check', $this->checkData($request->user(), $homework, $submissions, 'files.show'));
    }

    /** The check page's data; the teacher app uses it with its own file links. */
    public function checkData(User $u, Homework $homework, SubmissionService $submissions, string $fileRoute): array
    {
        $mine = $this->myClassIds($u, AcademicSession::current());
        abort_unless($mine === null || $mine->contains($homework->class_id) || $homework->created_by === $u->id, 403);
        $homework->load(['schoolClass:id,name', 'section:id,name', 'subject:id,name']);
        $roster = StudentEnrollment::query()->where('session_id', $homework->session_id)->where('class_id', $homework->class_id)->where('status', 'active')
            ->when($homework->section_id, fn ($q) => $q->where('section_id', $homework->section_id))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch'), 'section:id,name'])->get()
            ->filter(fn ($e) => $e->student && $e->student->status === 'active')
            ->sortBy(fn ($e) => sprintf('%s|%06d|%s', $e->section?->name, $e->roll_no ?? 999999, $e->student->name))->values();
        $checks = HomeworkCheck::query()->where('homework_id', $homework->id)->get()->keyBy('student_id');
        $subs = HomeworkSubmission::query()->where('homework_id', $homework->id)->with(['events.user:id,name', 'submitter:id,name'])->get()->keyBy('student_id');
        $subFiles = $submissions->filesFor($subs->values()->flatMap(fn ($x) => $x->events->concat([$x])));

        return [
            'homework' => ['id' => $homework->id, 'title' => $homework->title, 'description' => $homework->description, 'class_id' => $homework->class_id, 'section_id' => $homework->section_id, 'subject_id' => $homework->subject_id, 'class' => $homework->schoolClass?->name, 'section' => $homework->section?->name, 'subject' => $homework->subject?->name, 'assigned_on' => $homework->assigned_on?->toDateString(), 'due_on' => $homework->due_on->toDateString(), 'attachments' => $this->files($homework->attachments ?? [], $fileRoute), 'submission_type' => $homework->submission_type ?: 'none', 'allow_resubmit' => (bool) $homework->allow_resubmit, 'can_manage' => $this->canManage($u, $homework)],
            'students' => $roster->map(fn ($e) => ['id' => $e->student_id, 'name' => $e->student->name, 'roll_no' => $e->roll_no, 'section' => $e->section?->name, 'status' => $checks->get($e->student_id)?->status, 'remark' => $checks->get($e->student_id)?->remark,
                'submission' => $this->submissionRow($subs->get($e->student_id), $subFiles, $fileRoute)])->values(),
            'submissionType' => $homework->submission_type ?: 'none',
            'submissionCounts' => ['waiting' => $subs->filter->awaitingReview()->count(), 'returned' => $subs->where('status', HomeworkSubmission::RETURNED)->count(), 'completed' => $subs->where('status', HomeworkSubmission::COMPLETED)->count(), 'total' => $subs->count()],
            'canCheck' => $u->is_owner || $u->hasAnyPermission(['homework.create', 'homework.edit']),
        ];
    }

    public function saveChecks(Request $request, Homework $homework): RedirectResponse|JsonResponse
    {
        $u = $request->user();
        $mine = $this->myClassIds($u, AcademicSession::current());
        abort_unless($mine === null || $mine->contains($homework->class_id) || $homework->created_by === $u->id, 403);
        $data = $request->validate(['checks' => ['required', 'array'], 'checks.*.status' => ['nullable', Rule::in(array_keys(HomeworkCheck::STATUSES))], 'checks.*.remark' => ['nullable', 'string', 'max:150']]);
        $allowed = StudentEnrollment::query()->where('session_id', $homework->session_id)->where('class_id', $homework->class_id)->pluck('student_id')->flip();
        $n = 0;
        DB::transaction(function () use ($data, $allowed, $homework, $u, &$n) {
            foreach ($data['checks'] as $sid => $c) {
                if (! $allowed->has((int) $sid)) {
                    continue;
                }
                if (blank($c['status'] ?? null)) {
                    HomeworkCheck::query()->where('homework_id', $homework->id)->where('student_id', $sid)->delete();

                    continue;
                }
                HomeworkCheck::query()->updateOrCreate(['homework_id' => $homework->id, 'student_id' => (int) $sid], ['status' => $c['status'], 'remark' => $c['remark'] ?? null, 'checked_by' => $u->id]);
                $n++;
            }
        });

        return $this->respondDone($request, "Saved for {$n} ".str('student')->plural($n).'.', ['saved' => $n]);
    }

    /** Teacher accepts a hand-in (complete) or sends it back with a note (return). */
    public function review(Request $request, HomeworkSubmission $submission, SubmissionService $submissions): RedirectResponse|JsonResponse
    {
        $u = $request->user();
        $homework = $submission->homework;
        abort_unless($homework, 404);
        $mine = $this->myClassIds($u, AcademicSession::current());
        abort_unless($mine === null || $mine->contains($homework->class_id) || $homework->created_by === $u->id, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['complete', 'return'])], 'feedback' => ['nullable', 'string', 'max:1000']]);
        $s = $submissions->review($submission, $u, $data['action'], $data['feedback'] ?? null);

        return $this->respondDone($request, $data['action'] === 'complete' ? 'Marked complete. The family has been told.' : 'Returned for correction. The family has been told.', ['submission' => ['id' => $s->id, 'status' => $s->status, 'feedback' => $s->feedback]]);
    }

    private function submissionRow(?HomeworkSubmission $s, array $files, string $fileRoute = 'files.show'): ?array
    {
        if (! $s) {
            return null;
        }
        $file = fn ($u) => isset($files[$u]) ? ['name' => $files[$u]->original_name, 'url' => route($fileRoute, ['uuid' => $u]), 'mime' => $files[$u]->mime] : null;

        return [
            'id' => $s->id, 'status' => $s->status, 'status_label' => HomeworkSubmission::LABELS[$s->status] ?? $s->status,
            'body' => $s->body, 'version' => $s->version, 'by' => $s->submitter?->name,
            'submitted_at' => $s->submitted_at?->toIso8601String(), 'late' => $s->submitted_at && LocalDate::of($s->submitted_at)->greaterThan($s->homework?->due_on ?? now()),
            'feedback' => $s->feedback,
            'attachments' => collect($s->attachments ?? [])->map($file)->filter()->values(),
            'history' => $s->events->map(fn ($e) => ['action' => $e->action, 'by' => $e->user?->name, 'note' => $e->note, 'at' => $e->created_at?->toIso8601String(), 'attachments' => collect($e->attachments ?? [])->map($file)->filter()->values()])->values(),
        ];
    }

    private function assertClass(User $u, int $classId, ?int $sectionId, ?AcademicSession $session): void
    {
        abort_unless(SchoolClass::query()->whereKey($classId)->exists(), 404);
        if ($sectionId && ! Section::query()->whereKey($sectionId)->where('class_id', $classId)->exists()) {
            throw ValidationException::withMessages(['section_id' => 'This section is not in the chosen class.']);
        }
        $mine = $this->myClassIds($u, $session);
        if ($mine !== null && ! $mine->contains($classId)) {
            throw ValidationException::withMessages(['class_id' => 'You can set homework only for classes you teach.']);
        }
    }

    public function files(array $uuids, string $route = 'files.show'): array
    {
        return $uuids ? StoredFile::query()->whereIn('uuid', $uuids)->where('institution_id', $this->tenant->id())->get(['uuid', 'original_name', 'mime', 'size_bytes'])
            ->map(fn ($f) => ['name' => $f->original_name, 'url' => route($route, ['uuid' => $f->uuid]), 'mime' => $f->mime, 'size' => (int) $f->size_bytes])->all() : [];
    }

    private function validated(Request $request, bool $update = false): array
    {
        return $request->validate([
            'class_id' => ['required', 'integer', TenantRules::exists('classes')],
            'section_id' => ['nullable', 'integer', TenantRules::exists('sections')],
            'subject_id' => ['nullable', 'integer', TenantRules::exists('subjects')],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'assigned_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:assigned_on'],
            'files' => [$update ? 'prohibited' : 'nullable', 'array', 'max:3'], 'files.*' => ['file', 'max:5120'],
            'submission_type' => ['nullable', Rule::in(array_keys(Homework::SUBMISSION_TYPES))],
            'allow_resubmit' => ['nullable', 'boolean'],
        ]);
    }
}
