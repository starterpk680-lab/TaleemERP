<?php

namespace App\Modules\Diary;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Section;
use App\Models\Extras\DiaryEntry;
use App\Models\Institution;
use App\Models\StoredFile;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Daily diary / classwork. Teachers write for the classes they teach (class
 * teacher or subject teacher); owners and "diary.all" users for any class.
 * Parents and students see published entries of the child's class/section.
 */
class DiaryService
{
    public function __construct(private TenantContext $tenant, private NotificationService $notifications) {}

    public function managesAll(User $u): bool
    {
        return $u->is_owner || $u->hasPermission('diary.all');
    }

    /** Class ids the user teaches in the session; null means every class. */
    public function classIdsFor(User $u, ?AcademicSession $session): ?Collection
    {
        if ($this->managesAll($u)) {
            return null;
        }
        $emp = $u->employee?->id;
        if (! $emp) {
            return collect();
        }
        $own = Section::query()->where('class_teacher_id', $emp)->pluck('class_id');
        $taught = $session ? DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $session->id)->where('teacher_id', $emp)->pluck('class_id') : collect();

        return $own->merge($taught)->map(fn ($i) => (int) $i)->unique()->values();
    }

    public function canManage(User $u, DiaryEntry $e): bool
    {
        return $this->managesAll($u) || $e->created_by === $u->id;
    }

    /** Marks an entry published and tells the class's parents and students (in-app now, push from Phase 4). */
    public function publish(DiaryEntry $e): int
    {
        $e->forceFill(['status' => DiaryEntry::PUBLISHED, 'published_at' => now(), 'publish_at' => null])->save();
        $e->loadMissing(['subject:id,name', 'schoolClass:id,name']);
        $title = 'Diary: '.($e->subject?->name ?? $e->schoolClass?->name ?? 'Class').' · '.$e->entry_date->format('d M');
        $body = Str::limit(trim(($e->title ? $e->title.' — ' : '').strip_tags($e->body)), 180);

        return $this->notifications->notify(
            $this->notifications->portalUserIds(null, [$e->class_id], true, true, $e->section_id),
            'diary',
            $title,
            $body,
            route('tenant.portal.diary', ['institution' => $this->tenant->require()->slug]),
        );
    }

    /** Publishes scheduled entries whose time has come (runs every minute from the scheduler, for every school). */
    public function releaseDue(): int
    {
        $count = 0;
        $due = $this->tenant->bypass(fn () => DiaryEntry::query()->withoutGlobalScope('branch')->where('status', DiaryEntry::SCHEDULED)->where('publish_at', '<=', now())->get());
        foreach ($due->groupBy('institution_id') as $institutionId => $entries) {
            $institution = Institution::query()->find($institutionId);
            if (! $institution || $institution->isClosed()) {
                continue;
            }
            $this->tenant->runAs($institution, function () use ($entries, &$count) {
                foreach ($entries as $e) {
                    $this->publish($e);
                    $count++;
                }
            });
        }

        return $count;
    }

    /**
     * Published entries for one child, newest first. $updatedSince lets the app
     * download only what changed since its last sync.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forStudent(Student $child, int $limit = 60, ?string $before = null, ?string $updatedSince = null, string $fileRoute = 'files.show'): Collection
    {
        $e = $child->currentEnrollment;
        if (! $e) {
            return collect();
        }
        $rows = DiaryEntry::query()->withoutGlobalScope('branch')->published()
            ->where('session_id', $e->session_id)->where('class_id', $e->class_id)
            ->where(fn ($q) => $q->whereNull('section_id')->orWhere('section_id', $e->section_id))
            ->when($before, fn ($q) => $q->where('entry_date', '<', $before))
            ->when($updatedSince, fn ($q) => $q->where('updated_at', '>', $updatedSince))
            ->with(['subject:id,name', 'author:id,name'])
            ->orderByDesc('entry_date')->orderByDesc('id')->limit($limit)->get();

        return $rows->map(fn (DiaryEntry $d) => $this->row($d, $fileRoute));
    }

    /** @return array<string, mixed> */
    public function row(DiaryEntry $d, string $fileRoute = 'files.show'): array
    {
        return [
            'id' => $d->id,
            'date' => $d->entry_date->toDateString(),
            'subject' => $d->subject?->name,
            'title' => $d->title,
            'body' => $d->body,
            'teacher' => $d->author?->name,
            'attachments' => $this->files($d->attachments ?? [], $fileRoute),
            'updated_at' => $d->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array{name: string, url: string, mime: string|null, size: int|null}> */
    public function files(array $uuids, string $route = 'files.show'): array
    {
        if ($uuids === []) {
            return [];
        }
        $files = StoredFile::query()->whereIn('uuid', $uuids)->where('institution_id', $this->tenant->id())->get(['uuid', 'original_name', 'mime', 'size_bytes'])->keyBy('uuid');

        return collect($uuids)->map(fn ($u) => $files->get($u))->filter()
            ->map(fn ($f) => ['name' => $f->original_name, 'url' => route($route, ['uuid' => $f->uuid]), 'mime' => $f->mime, 'size' => (int) $f->size_bytes])->values()->all();
    }
}
