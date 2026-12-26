<?php

namespace App\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Institution;
use App\Models\StoredFile;
use App\Models\User;
use App\Modules\Portal\PortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves private uploads only to users of the owning institution. */
class FileController extends Controller
{
    public function show(Request $request, string $uuid): StreamedResponse
    {
        $file = StoredFile::query()->where('uuid', $uuid)->firstOrFail();
        $user = $request->user();

        $allowed = $user->isSuperAdmin()
            || ($file->institution_id !== null && (int) $file->institution_id === (int) $user->institution_id);

        abort_unless($allowed, 404);

        // Homework hand-ins: a parent or student sees only their own children's work.
        if ($file->purpose === 'submission' && $user->isPortalUser()) {
            abort_unless($this->ownSubmissionFile($user, $file->uuid), 404);
        }

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($file->disk)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $disposition);
    }

    private function ownSubmissionFile(User $user, string $uuid): bool
    {
        // The /files route sits outside the school's URL, so look up the children inside the file owner's school.
        $institution = Institution::query()->find($user->institution_id);
        if (! $institution) {
            return false;
        }
        $children = app(TenantContext::class)->runAs($institution, fn () => app(PortalService::class)->children($user)->pluck('id'));
        if ($children->isEmpty()) {
            return false;
        }
        $needle = json_encode($uuid);

        return HomeworkSubmission::query()->withoutGlobalScopes()->where('institution_id', $institution->id)->whereIn('student_id', $children)
            ->where(fn ($q) => $q->whereJsonContains('attachments', $uuid)
                ->orWhereHas('events', fn ($e) => $e->withoutGlobalScopes()->whereRaw('JSON_CONTAINS(attachments, ?)', [$needle])))
            ->exists();
    }
}
