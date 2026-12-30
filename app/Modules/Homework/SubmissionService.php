<?php

namespace App\Modules\Homework;

use App\Core\Files\FileStorage;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Extras\HomeworkSubmission;
use App\Models\StoredFile;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use App\Support\LocalDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Homework hand-in and review. A parent (or the student) submits text, photos
 * or PDFs; the teacher marks it complete or returns it for correction with a
 * note. Every step is written to the submission's history. Notifications are
 * sent separately and never change the submission's status.
 */
class SubmissionService
{
    public const MAX_FILES = 5;

    public function __construct(
        private TenantContext $tenant,
        private FileStorage $storage,
        private PlanLimits $limits,
        private NotificationService $notifications,
    ) {}

    /** The homework, only if it was set for this child's class (and section). Otherwise 404. */
    public function homeworkForChild(Student $child, int $homeworkId): Homework
    {
        $e = $child->currentEnrollment;
        abort_if(! $e || $child->status !== 'active', 404, 'Homework not found.');

        return Homework::query()->withoutGlobalScope('branch')->whereKey($homeworkId)
            ->where('session_id', $e->session_id)->where('class_id', $e->class_id)
            ->where(fn ($q) => $q->whereNull('section_id')->orWhere('section_id', $e->section_id))
            ->firstOr(fn () => abort(404, 'Homework not found.'));
    }

    /**
     * @param  UploadedFile[]  $files
     */
    public function submit(Homework $homework, Student $student, User $by, ?string $body, array $files): HomeworkSubmission
    {
        $type = $homework->submission_type ?: 'none';
        if ($type === 'none') {
            throw ValidationException::withMessages(['body' => 'This homework is checked in class. Nothing needs to be handed in here.']);
        }
        $body = trim((string) $body) ?: null;
        $files = array_values(array_filter($files));
        if (count($files) > self::MAX_FILES) {
            throw ValidationException::withMessages(['files' => 'You can attach up to '.self::MAX_FILES.' files.']);
        }
        $images = collect($files)->every(fn (UploadedFile $f) => str_starts_with((string) $f->getMimeType(), 'image/'));
        match ($type) {
            'text' => $body ?? throw ValidationException::withMessages(['body' => 'Please write the answer.']),
            'photo' => ($files && $images) ?: throw ValidationException::withMessages(['files' => 'Please add at least one photo of the work.']),
            'document' => $files ?: throw ValidationException::withMessages(['files' => 'Please attach the file (PDF or photo).']),
            default => ($body || $files) ?: throw ValidationException::withMessages(['body' => 'Write an answer or attach a photo or file.']),
        };

        $existing = HomeworkSubmission::query()->where('homework_id', $homework->id)->where('student_id', $student->id)->first();
        if ($existing?->status === HomeworkSubmission::COMPLETED) {
            throw ValidationException::withMessages(['body' => 'The teacher has already marked this homework complete.']);
        }
        if ($existing?->awaitingReview() && ! $homework->allow_resubmit) {
            throw ValidationException::withMessages(['body' => 'This homework was already handed in. The teacher will review it.']);
        }

        $uuids = [];
        foreach ($files as $f) {
            $this->limits->assertCanStore($this->tenant->require(), (int) $f->getSize(), 'files');
            $uuids[] = $this->storage->store($f, 'submission', 'files')->uuid;
        }

        $submission = DB::transaction(function () use ($homework, $student, $by, $body, $uuids, $existing) {
            $resubmit = $existing !== null;
            $s = $existing ?? new HomeworkSubmission(['homework_id' => $homework->id, 'student_id' => $student->id]);
            $s->fill([
                'status' => $resubmit ? HomeworkSubmission::RESUBMITTED : HomeworkSubmission::SUBMITTED,
                'body' => $body, 'attachments' => $uuids,
                'version' => $resubmit ? $s->version + 1 : 1,
                'submitted_by' => $by->id, 'submitted_at' => now(),
            ])->save();
            $s->events()->create(['action' => $resubmit ? 'resubmitted' : 'submitted', 'user_id' => $by->id, 'note' => $body ? Str::limit($body, 500) : null, 'attachments' => $uuids]);

            return $s;
        });

        $late = LocalDate::today()->greaterThan($homework->due_on) ? ' (late)' : '';
        $this->notifications->notify(
            array_filter([$homework->created_by]),
            'homework',
            ($submission->version > 1 ? 'Resubmitted: ' : 'Handed in: ').$homework->title,
            $student->name.$late,
            route('tenant.homework.check', ['institution' => $this->tenant->require()->slug, 'homework' => $homework->id]),
            $by->id,
        );

        return $submission;
    }

    /** Teacher's decision: "complete" or "return" (return needs a note for the parent). */
    public function review(HomeworkSubmission $s, User $by, string $action, ?string $feedback): HomeworkSubmission
    {
        $feedback = trim((string) $feedback) ?: null;
        if ($action === 'return' && ! $feedback) {
            throw ValidationException::withMessages(['feedback' => 'Write what needs to be corrected.']);
        }
        if ($action === 'return' && $s->status === HomeworkSubmission::RETURNED) {
            throw ValidationException::withMessages(['feedback' => 'This work is already returned. Wait for the corrected version.']);
        }
        $homework = $s->homework;

        DB::transaction(function () use ($s, $by, $action, $feedback, $homework) {
            $s->forceFill([
                'status' => $action === 'complete' ? HomeworkSubmission::COMPLETED : HomeworkSubmission::RETURNED,
                'feedback' => $feedback, 'reviewed_by' => $by->id, 'reviewed_at' => now(),
            ])->save();
            $s->events()->create(['action' => $action === 'complete' ? 'completed' : 'returned', 'user_id' => $by->id, 'note' => $feedback]);

            // Keep the class "who did it" list in step with the review.
            if ($action === 'complete') {
                $late = $s->submitted_at && LocalDate::of($s->submitted_at)->greaterThan($homework->due_on);
                HomeworkCheck::query()->updateOrCreate(['homework_id' => $homework->id, 'student_id' => $s->student_id], ['status' => $late ? 'late' : 'done', 'remark' => $feedback ? Str::limit($feedback, 150, '') : null, 'checked_by' => $by->id]);
            } else {
                // Returned: not finished yet, so clear any earlier tick for this student.
                HomeworkCheck::query()->where('homework_id', $homework->id)->where('student_id', $s->student_id)->delete();
            }
        });

        $title = ($action === 'complete' ? 'Homework checked: ' : 'Homework returned: ').$homework->title;
        $body = $s->student?->name.($feedback ? ' — '.Str::limit($feedback, 160) : '');
        $this->notifications->notify($this->familyUserIds($s->student_id), 'homework', $title, $body, route('tenant.portal.homework', ['institution' => $this->tenant->require()->slug, 'child' => $s->student_id]), $by->id);

        return $s;
    }

    /** The student's own login and their parents' logins. */
    public function familyUserIds(int $studentId): array
    {
        $ids = DB::table('students')->where('id', $studentId)->whereNotNull('user_id')->pluck('user_id')
            ->merge(DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')->where('guardian_student.student_id', $studentId)->whereNotNull('guardians.user_id')->pluck('guardians.user_id'));

        return User::query()->whereIn('id', $ids->unique())->where('status', 'active')->pluck('id')->all();
    }

    /** What the parent/student app shows for one homework. */
    public static function row(?HomeworkSubmission $s, string $fileRoute, array $files = []): ?array
    {
        if (! $s) {
            return null;
        }

        return [
            'id' => $s->id,
            'status' => $s->status,
            'status_label' => HomeworkSubmission::LABELS[$s->status] ?? $s->status,
            'body' => $s->body,
            'attachments' => collect($s->attachments ?? [])->map(fn ($u) => $files[$u] ?? null)->filter()
                ->map(fn ($f) => ['name' => $f->original_name, 'url' => route($fileRoute, ['uuid' => $f->uuid]), 'mime' => $f->mime, 'size' => (int) $f->size_bytes])->values()->all(),
            'version' => $s->version,
            'submitted_at' => $s->submitted_at?->toIso8601String(),
            'feedback' => $s->feedback,
            'reviewed_at' => $s->reviewed_at?->toIso8601String(),
        ];
    }

    /** Stored files for many submissions, keyed by uuid (one query). */
    public function filesFor(iterable $submissions): array
    {
        $uuids = collect($submissions)->flatMap(fn ($s) => $s?->attachments ?? [])->unique()->values();

        return $uuids->isEmpty() ? [] : StoredFile::query()->whereIn('uuid', $uuids)->where('institution_id', $this->tenant->id())->get(['uuid', 'original_name', 'mime', 'size_bytes'])->keyBy('uuid')->all();
    }
}
