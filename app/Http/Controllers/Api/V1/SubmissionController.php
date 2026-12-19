<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Extras\HomeworkSubmission;
use App\Modules\Homework\SubmissionService;
use App\Modules\Portal\PortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parent/student app: hand in homework (text, photos, PDF). */
class SubmissionController extends Controller
{
    public function __construct(private PortalService $portal, private SubmissionService $submissions) {}

    public function store(Request $request, int $child, int $homework): JsonResponse
    {
        $c = $this->portal->children($request->user())->firstWhere('id', $child);
        abort_if($c === null, 404, 'Student not found.');
        $h = $this->submissions->homeworkForChild($c, $homework);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.SubmissionService::MAX_FILES],
            'files.*' => ['file', 'max:8192'],
        ]);

        $s = $this->submissions->submit($h, $c, $request->user(), $data['body'] ?? null, (array) $request->file('files', []));

        return response()->json(['submission' => SubmissionService::row($s, 'api.v1.files.show', $this->submissions->filesFor([$s]))], $s->version > 1 ? 200 : 201);
    }

    /** Full history of one hand-in (versions, returns, feedback). */
    public function show(Request $request, int $child, int $homework): JsonResponse
    {
        $c = $this->portal->children($request->user())->firstWhere('id', $child);
        abort_if($c === null, 404, 'Student not found.');
        $h = $this->submissions->homeworkForChild($c, $homework);
        $s = HomeworkSubmission::query()->where('homework_id', $h->id)->where('student_id', $c->id)->with('events.user:id,name')->first();
        $files = $this->submissions->filesFor($s ? $s->events->concat([$s]) : []);

        return response()->json([
            'submission' => SubmissionService::row($s, 'api.v1.files.show', $files),
            'history' => $s ? $s->events->map(fn ($e) => [
                'action' => $e->action, 'by' => $e->user?->name, 'note' => $e->note, 'at' => $e->created_at?->toIso8601String(),
                'attachments' => collect($e->attachments ?? [])->map(fn ($u) => $files[$u] ?? null)->filter()->map(fn ($f) => ['name' => $f->original_name, 'url' => route('api.v1.files.show', ['uuid' => $f->uuid])])->values(),
            ])->values() : [],
        ]);
    }
}
