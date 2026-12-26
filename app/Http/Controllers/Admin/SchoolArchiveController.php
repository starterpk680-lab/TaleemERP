<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Jobs\ArchiveSchool;
use App\Jobs\RestoreSchool;
use App\Models\Institution;
use App\Models\InstitutionArchive;
use App\Modules\Platform\Archive\SchoolArchiver;
use App\Modules\Platform\Archive\SchoolClosure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Super admin: close, reopen, delete and erase schools; school backup files and restore. */
class SchoolArchiveController extends Controller
{
    public function __construct(private SchoolClosure $closure, private SchoolArchiver $archiver, private AuditLogger $audit) {}

    private function confirmName(Request $request, Institution|InstitutionArchive $school): void
    {
        $request->validate(['confirm' => ['required', 'string']]);
        if (mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower(trim($school->name))) {
            throw ValidationException::withMessages(['confirm' => "Type the school's name exactly: {$school->name}"]);
        }
    }

    public function close(Request $request, Institution $institution): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->confirmName($request, $institution);
        abort_if($institution->isClosed(), 422, 'Already closed.');
        $this->closure->close($institution, $data['reason'], $request->user());
        $this->toast("{$institution->name} is closed. Nobody can sign in. Its data is kept until ".$institution->fresh()->purge_after->format('d M Y').'; a backup is being made now.');

        return back();
    }

    public function reopen(Request $request, Institution $institution): RedirectResponse
    {
        abort_unless($institution->isClosed(), 422, 'This school is not closed.');
        $this->closure->reopen($institution, $request->user());
        $this->toast("{$institution->name} is open again. Everyone signs in as before.");

        return back();
    }

    public function destroy(Request $request, Institution $institution): RedirectResponse
    {
        $this->confirmName($request, $institution);
        $erase = $request->boolean('erase');
        if ($erase && $request->input('erase_confirm') !== 'ERASE') {
            throw ValidationException::withMessages(['erase_confirm' => 'Type ERASE to delete with no backup kept.']);
        }
        $name = $institution->name;
        $this->closure->deleteNow($institution, $request->user(), $erase);
        $this->toast($erase ? "{$name} is being erased. No backup is kept." : "{$name} is being deleted. Its backup is made and checked first; find it under School backups.");

        return redirect()->route('admin.institutions.index');
    }

    public function backup(Request $request, Institution $institution): RedirectResponse
    {
        ArchiveSchool::dispatch($institution->id, 'manual', $request->user()->id);
        $this->toast('The backup is being made. It appears under School backups in a minute or two.');

        return back();
    }

    public function index(): Response
    {
        return Inertia::render('admin/school-backups/index', [
            'archives' => InstitutionArchive::query()->latest('id')->limit(300)->get()->map(fn (InstitutionArchive $a) => [
                'id' => $a->id, 'name' => $a->name, 'slug' => $a->slug, 'kind' => $a->kind, 'kind_label' => InstitutionArchive::KINDS[$a->kind] ?? $a->kind,
                'status' => $a->status, 'error' => $a->error, 'bytes' => $a->bytes, 'encrypted' => $a->encrypted, 'stats' => $a->stats, 'created_at' => $a->created_at?->toIso8601String(),
                'school_exists' => Institution::withTrashed()->whereKey($a->original_institution_id)->exists(),
                'restore_status' => $a->restore_status, 'restore_error' => $a->restore_error, 'restored_at' => $a->restored_at?->toIso8601String(), 'restore_slug' => $a->restore_slug,
            ]),
            'closed' => Institution::query()->where('status', Institution::STATUS_CLOSED)->orderBy('purge_after')->get(['id', 'name', 'slug', 'closed_at', 'purge_after', 'close_reason'])
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'slug' => $i->slug, 'closed_at' => $i->closed_at?->toIso8601String(), 'purge_after' => $i->purge_after?->toIso8601String(), 'reason' => $i->close_reason]),
            'graceDays' => SchoolClosure::GRACE_DAYS,
        ]);
    }

    public function download(Request $request, InstitutionArchive $archive): BinaryFileResponse
    {
        abort_unless($archive->status === 'ready' && $archive->path() && is_file($archive->path()), 404);
        $this->audit->log('school_backup_downloaded', null, "Downloaded the backup of {$archive->name} (#{$archive->id}).", null, null, null, $request->user()->id);

        return response()->download($archive->path(), $archive->file);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2097152']], ['file.max' => 'The file is larger than 2 GB.']);
        $name = 'uploaded-'.now()->format('Ymd-His').'-'.Str::random(6).'.zip';
        $request->file('file')->move($this->archiver->directory(), $name);
        $archive = InstitutionArchive::query()->create(['original_institution_id' => 0, 'name' => 'Uploaded backup', 'slug' => '-', 'kind' => 'uploaded', 'status' => 'pending',
            'file' => $name, 'bytes' => filesize($this->archiver->directory().'/'.$name), 'checksum' => null, 'encrypted' => true, 'created_by' => $request->user()->id]);
        try {
            $m = $this->archiver->verify($archive);
            $archive->forceFill(['original_institution_id' => $m['institution']['id'], 'name' => $m['institution']['name'], 'slug' => $m['institution']['slug'],
                'checksum' => hash_file('sha256', (string) $archive->path()), 'status' => 'ready',
                'stats' => ['rows' => array_sum($m['tables']), 'users' => $m['tables']['users'] ?? 0, 'students' => $m['tables']['students'] ?? 0, 'files' => count($m['files'])]])->save();
        } catch (\Throwable $e) {
            @unlink((string) $archive->path());
            $archive->delete();
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $this->toast("Backup of {$archive->name} uploaded and checked. You can restore it now.");

        return back();
    }

    /** What would stop a restore (shown before restoring). */
    public function check(Request $request, InstitutionArchive $archive): JsonResponse
    {
        $slug = $this->slug($request);
        try {
            $problems = $this->archiver->conflicts($archive, $slug);
        } catch (\Throwable $e) {
            $problems = [$e->getMessage()];
        }

        return response()->json(['problems' => $problems]);
    }

    public function restore(Request $request, InstitutionArchive $archive): RedirectResponse
    {
        $this->confirmName($request, $archive);
        abort_unless($archive->status === 'ready', 422, 'This backup is not ready.');
        $slug = $this->slug($request);
        if ($problems = $this->archiver->conflicts($archive, $slug)) {
            throw ValidationException::withMessages(['restore' => implode(' ', $problems)]);
        }
        $archive->forceFill(['restore_status' => 'queued', 'restore_error' => null])->save();
        RestoreSchool::dispatch($archive->id, $slug, $request->user()->id);
        $this->toast("Restoring {$archive->name}. It takes a minute or two; everyone then signs in with their old password.");

        return back();
    }

    public function status(InstitutionArchive $archive): JsonResponse
    {
        return response()->json($archive->only(['status', 'error', 'restore_status', 'restore_error', 'restore_slug']));
    }

    public function remove(Request $request, InstitutionArchive $archive): RedirectResponse
    {
        $this->confirmName($request, $archive);
        if ($archive->path() && is_file($archive->path())) {
            @unlink($archive->path());
        }
        $this->audit->log('school_backup_deleted', null, "Deleted the backup of {$archive->name} (#{$archive->id}).", null, null, null, $request->user()->id);
        $archive->delete();
        $this->toast('Backup deleted.');

        return back();
    }

    private function slug(Request $request): ?string
    {
        $data = $request->validate(['slug' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/']], ['slug.regex' => 'Use small letters, numbers and dashes (3 to 60 characters).']);

        return $data['slug'] ?? null;
    }
}
