<?php

namespace App\Http\Controllers\Tenant\Exams;

use App\Core\Records\RecordLock;
use App\Http\Controllers\Controller;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Modules\Exams\ExamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/** The marks entry grid for one paper, with autosave. */
class MarksController extends Controller
{
    public function __construct(private ExamService $exams) {}

    public function sheet(Request $request, Exam $exam, ExamPaper $paper): Response|JsonResponse
    {
        abort_unless($paper->exam_id === $exam->id, 404);
        abort_unless($this->exams->canEnter($request->user(), $paper), 403, 'You can enter marks only for subjects you teach.');
        $paper->load(['subject:id,name', 'schoolClass:id,name']);
        $roster = $this->exams->roster($exam, $paper->class_id);
        $marks = ExamMark::query()->where('paper_id', $paper->id)->get()->keyBy('student_id');
        $enterable = $this->exams->enterablePaperIds($request->user(), $exam);
        $siblings = $exam->papers()->with(['subject:id,name', 'schoolClass:id,name'])->get()
            ->filter(fn ($p) => $enterable === null || $enterable->contains($p->id))
            ->sortBy(fn ($p) => ($p->schoolClass?->name ?? '').'|'.($p->subject?->name ?? ''))
            ->map(fn ($p) => ['id' => $p->id, 'label' => ($p->schoolClass?->name ?? '').' · '.($p->subject?->name ?? '')])->values();

        return $this->respondPage($request, 'tenant/exams/marks', [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'published' => $exam->isPublished(), 'can_correct' => $exam->isPublished() && $request->user()->hasPermission('results.correct')],
            'paper' => ['id' => $paper->id, 'class' => $paper->schoolClass?->name, 'subject' => $paper->subject?->name, 'total_marks' => $paper->total_marks, 'pass_marks' => $paper->passMarks($this->exams->grading()['pass_percentage']), 'date' => $paper->date?->toDateString()],
            'students' => $roster->map(function ($e) use ($marks) {
                $m = $marks->get($e->student_id);

                return ['id' => $e->student_id, 'name' => $e->student->name, 'admission_no' => $e->student->admission_no, 'roll_no' => $e->roll_no, 'section' => $e->section?->name,
                    'marks' => $m?->marks, 'is_absent' => (bool) $m?->is_absent, 'remark' => $m?->remark,
                    'locked' => $m !== null && app(RecordLock::class)->isLocked('exam_marks', $m->created_at)];
            })->values(),
            'lockRule' => app(RecordLock::class)->info('exam_marks', $request->user()),
            'papers' => $siblings,
        ]);
    }

    public function save(Request $request, Exam $exam, ExamPaper $paper): JsonResponse
    {
        abort_unless($paper->exam_id === $exam->id, 404);
        abort_unless($this->exams->canEnter($request->user(), $paper), 403);
        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.marks' => ['nullable'],
            'entries.*.is_absent' => ['boolean'],
            'entries.*.remark' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);
        $paper->setRelation('exam', $exam);
        $saved = $this->exams->saveMarks($paper, $data['entries'], $request->user(), $data['reason'] ?? null);

        return response()->json(['saved' => $saved, 'at' => now()->toIso8601String()]);
    }
}
