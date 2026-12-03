<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Question;
use App\Models\QuestionPaper;
use App\Models\QuestionPaperItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamAndPaperController extends Controller
{
    public function exams(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        return response()->json([
            'data' => Exam::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
        ]);
    }

    public function storeExam(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'exam_type' => ['required', 'string', 'max:60'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $exam = Exam::create([...$validated, 'branch_id' => $branchId, 'status' => 'scheduled']);
        return response()->json(['message' => 'Exam created.', 'data' => $exam], 201);
    }

    public function questions(Request $request): JsonResponse
    {
        $query = Question::query();
        if ($type = $request->query('question_type')) {
            $query->where('question_type', $type);
        }
        if ($diff = $request->query('difficulty')) {
            $query->where('difficulty', $diff);
        }
        if ($lang = $request->query('language_mode')) {
            $query->where('language_mode', $lang);
        }
        if ($subject = $request->query('subject_name')) {
            $query->where('subject_name', 'like', "%{$subject}%");
        }

        return response()->json($query->latest()->paginate(25));
    }

    public function storeQuestion(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_name' => ['required', 'string', 'max:100'],
            'chapter' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', 'max:120'],
            'question_type' => ['required', 'in:mcq,short,long,true_false,fill_blank,matching,math,image'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'marks' => ['required', 'numeric', 'min:0.5'],
            'language_mode' => ['required', 'in:en,ur,bilingual'],
            'question_text_en' => ['nullable', 'string'],
            'question_text_ur' => ['nullable', 'string'],
            'options_json' => ['nullable', 'array'],
            'correct_answer' => ['nullable', 'string', 'max:500'],
        ]);

        $question = Question::create($validated);
        return response()->json(['message' => 'Question added to bank.', 'data' => $question], 201);
    }

    public function generatePaper(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'subject_name' => ['required', 'string', 'max:100'],
            'class_or_batch' => ['nullable', 'string', 'max:120'],
            'duration_minutes' => ['integer', 'min:10', 'max:360'],
            'layout_mode' => ['required', 'in:en,ur,bilingual'],
            'question_ids' => ['nullable', 'array'],
            'auto_count' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paper = DB::transaction(function () use ($validated, $branchId) {
            $uniqueIds = array_values(array_unique($validated['question_ids'] ?? []));
            if (empty($uniqueIds)) {
                $uniqueIds = Question::where('subject_name', 'like', "%{$validated['subject_name']}%")
                    ->inRandomOrder()
                    ->limit($validated['auto_count'] ?? 10)
                    ->pluck('id')
                    ->all();
            }

            $questions = Question::whereIn('id', $uniqueIds)->get();
            $totalMarks = (float) $questions->sum('marks');

            $paper = QuestionPaper::create([
                'branch_id' => $branchId,
                'title' => $validated['title'],
                'subject_name' => $validated['subject_name'],
                'class_or_batch' => $validated['class_or_batch'] ?? null,
                'total_marks' => $totalMarks,
                'duration_minutes' => $validated['duration_minutes'] ?? 90,
                'layout_mode' => $validated['layout_mode'],
                'status' => 'draft',
            ]);

            foreach ($questions as $idx => $q) {
                QuestionPaperItem::create([
                    'paper_id' => $paper->id,
                    'question_id' => $q->id,
                    'sort_order' => $idx + 1,
                    'version_label' => 'A',
                ]);
            }

            return $paper;
        });

        return response()->json([
            'message' => 'Question paper generated without duplicate questions.',
            'data' => $paper->load('items.question'),
        ], 201);
    }

    public function saveMarks(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'subject_name' => ['required', 'string', 'max:100'],
            'max_marks' => ['required', 'numeric', 'min:1'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.obtained_marks' => ['required', 'numeric', 'min:0'],
        ]);

        foreach ($validated['entries'] as $entry) {
            $pct = ($entry['obtained_marks'] / $validated['max_marks']) * 100;
            $grade = $pct >= 80 ? 'A+' : ($pct >= 70 ? 'A' : ($pct >= 60 ? 'B' : ($pct >= 50 ? 'C' : ($pct >= 40 ? 'D' : 'F'))));

            ExamMark::updateOrCreate(
                [
                    'exam_id' => $validated['exam_id'],
                    'student_id' => $entry['student_id'],
                    'subject_name' => $validated['subject_name'],
                ],
                [
                    'branch_id' => $branchId,
                    'obtained_marks' => min($entry['obtained_marks'], $validated['max_marks']),
                    'max_marks' => $validated['max_marks'],
                    'grade' => $grade,
                ]
            );
        }

        return response()->json(['message' => 'Marks saved and grades calculated.']);
    }
}
