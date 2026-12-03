<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\GuardianParent;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\StudyMaterial;
use App\Models\TimetableEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimetableAndPortalController extends Controller
{
    public function timetable(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        return response()->json([
            'data' => TimetableEntry::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('day_of_week')
                ->orderBy('period_number')
                ->get(),
        ]);
    }

    public function storeTimetable(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'class_or_batch' => ['required', 'string', 'max:120'],
            'subject_name' => ['required', 'string', 'max:100'],
            'teacher_user_id' => ['nullable', 'integer'],
            'teacher_name' => ['nullable', 'string', 'max:150'],
            'day_of_week' => ['required', 'in:monday,tuesday,wednesday,thursday,friday,saturday'],
            'period_number' => ['required', 'integer', 'min:1', 'max:12'],
            'start_time' => ['required', 'string', 'max:20'],
            'end_time' => ['required', 'string', 'max:20'],
            'room' => ['nullable', 'string', 'max:60'],
            'is_break' => ['boolean'],
        ]);

        // Server-side teacher conflict detection
        if (empty($validated['is_break']) && !empty($validated['teacher_name'])) {
            $conflict = TimetableEntry::where('day_of_week', $validated['day_of_week'])
                ->where('period_number', $validated['period_number'])
                ->where('teacher_name', $validated['teacher_name'])
                ->first();

            if ($conflict) {
                return response()->json([
                    'message' => "Teacher conflict: {$validated['teacher_name']} is already assigned to {$conflict->class_or_batch} on {$validated['day_of_week']} Period {$validated['period_number']}.",
                ], 422);
            }
        }

        $entry = TimetableEntry::create([...$validated, 'branch_id' => $branchId]);
        return response()->json(['message' => 'Timetable slot added.', 'data' => $entry], 201);
    }

    public function homework(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        return response()->json([
            'data' => Homework::with('submissions')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
        ]);
    }

    public function storeHomework(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'class_or_batch' => ['required', 'string', 'max:120'],
            'subject_name' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['nullable', 'string'],
            'due_date' => ['required', 'date'],
        ]);

        $hw = Homework::create([
            ...$validated,
            'branch_id' => $branchId,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Homework assigned.', 'data' => $hw], 201);
    }

    public function submitHomework(Request $request, int $homeworkId): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'submission_text' => ['required', 'string'],
        ]);

        $sub = HomeworkSubmission::updateOrCreate(
            ['homework_id' => $homeworkId, 'student_id' => $validated['student_id']],
            ['submission_text' => $validated['submission_text'], 'status' => 'submitted']
        );

        return response()->json(['message' => 'Homework submitted.', 'data' => $sub], 201);
    }

    public function parentDashboard(Request $request): JsonResponse
    {
        $parent = GuardianParent::where('user_id', $request->user()->id)->first();
        if (!$parent) {
            return response()->json(['data' => ['children' => []]]);
        }

        $children = $parent->students()->with(['branch', 'currentEnrollment', 'currentFeeAgreement'])->get();
        return response()->json(['data' => ['parent' => $parent, 'children' => $children]]);
    }

    public function studentDashboard(Request $request): JsonResponse
    {
        $student = Student::with(['branch', 'currentEnrollment', 'currentFeeAgreement'])
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$student) {
            return response()->json(['data' => ['student' => null]]);
        }

        $materials = StudyMaterial::where('branch_id', $student->branch_id)->latest()->get();
        return response()->json(['data' => ['student' => $student, 'materials' => $materials]]);
    }
}
