<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Branch;
use App\Models\Course;
use App\Models\CustomFieldDefinition;
use App\Models\InstitutionAcademicConfig;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BranchAndAcademicController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function branches(): JsonResponse
    {
        return response()->json(['data' => Branch::orderByDesc('is_main')->get()]);
    }

    public function storeBranch(Request $request): JsonResponse
    {
        $institution = app('current_institution');
        $maxBranches = $institution->subscription?->plan?->max_branches ?? 1;

        if (Branch::count() >= $maxBranches) {
            return response()->json([
                'message' => "Plan limit reached: your current plan allows up to {$maxBranches} branch(es).",
            ], 422);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $branch = Branch::create([
            ...$validated,
            'is_main' => false,
            'status' => 'active',
        ]);

        $this->audit->record('create', 'Branch', $branch->id, null, $branch->toArray(), $institution->id, $branch->id, $request);

        return response()->json(['message' => 'Branch created.', 'data' => $branch], 201);
    }

    public function toggleBranchStatus(Request $request, int $id): JsonResponse
    {
        $branch = Branch::findOrFail($id);
        if ($branch->is_main) {
            return response()->json(['message' => 'Main Campus cannot be deactivated.'], 422);
        }
        $branch->update(['status' => $branch->status === 'active' ? 'inactive' : 'active']);

        return response()->json(['message' => 'Branch status updated.', 'data' => $branch]);
    }

    public function academicsOverview(): JsonResponse
    {
        $institution = app('current_institution');
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;

        $config = InstitutionAcademicConfig::firstOrCreate(
            ['institution_id' => $institution->id],
            ['academic_model' => $institution->institution_type === 'school' ? 'school' : 'academy']
        );

        $years = AcademicYear::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get();
        $classes = SchoolClass::with('sections')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->orderBy('numeric_order')->get();
        $courses = Course::with('batches')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get();
        $subjects = Subject::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get();

        return response()->json([
            'data' => compact('config', 'years', 'classes', 'courses', 'subjects'),
        ]);
    }

    public function updateAcademicConfig(Request $request): JsonResponse
    {
        $institution = app('current_institution');
        $validated = $request->validate([
            'academic_model' => ['required', 'in:school,academy,both'],
            'admission_no_prefix' => ['nullable', 'string', 'max:20'],
            'auto_admission_no' => ['boolean'],
        ]);

        $config = InstitutionAcademicConfig::updateOrCreate(
            ['institution_id' => $institution->id],
            $validated
        );

        return response()->json(['message' => 'Academic model updated.', 'data' => $config]);
    }

    public function storeClassAndSection(Request $request): JsonResponse
    {
        $branchId = app('current_branch_id') ?? Branch::where('is_main', true)->value('id');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'section_name' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1'],
        ]);

        $class = SchoolClass::create([
            'branch_id' => $branchId,
            'name' => $validated['name'],
        ]);

        if (!empty($validated['section_name'])) {
            Section::create([
                'branch_id' => $branchId,
                'class_id' => $class->id,
                'name' => $validated['section_name'],
                'capacity' => $validated['capacity'] ?? 40,
            ]);
        }

        return response()->json(['message' => 'Class created.', 'data' => $class->load('sections')], 201);
    }

    public function storeCourseAndBatch(Request $request): JsonResponse
    {
        $branchId = app('current_branch_id') ?? Branch::where('is_main', true)->value('id');
        $validated = $request->validate([
            'course_name' => ['required', 'string', 'max:120'],
            'duration_weeks' => ['nullable', 'integer', 'min:1'],
            'batch_name' => ['nullable', 'string', 'max:120'],
            'shift' => ['nullable', 'in:morning,afternoon,evening,weekend'],
            'schedule_text' => ['nullable', 'string', 'max:200'],
            'capacity' => ['nullable', 'integer', 'min:1'],
        ]);

        $course = Course::create([
            'branch_id' => $branchId,
            'name' => $validated['course_name'],
            'duration_weeks' => $validated['duration_weeks'] ?? null,
        ]);

        if (!empty($validated['batch_name'])) {
            Batch::create([
                'branch_id' => $branchId,
                'course_id' => $course->id,
                'name' => $validated['batch_name'],
                'shift' => $validated['shift'] ?? 'evening',
                'schedule_text' => $validated['schedule_text'] ?? null,
                'capacity' => $validated['capacity'] ?? 40,
            ]);
        }

        return response()->json(['message' => 'Course & batch created.', 'data' => $course->load('batches')], 201);
    }

    public function customFields(): JsonResponse
    {
        return response()->json([
            'data' => CustomFieldDefinition::where('entity_type', 'student')->orderBy('sort_order')->get(),
        ]);
    }

    public function storeCustomField(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'step_name' => ['required', 'string', 'max:60'],
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', 'in:text,number,date,dropdown,checkbox,radio,textarea,file'],
            'options_json' => ['nullable', 'array'],
            'is_required' => ['boolean'],
            'is_enabled' => ['boolean'],
        ]);

        $field = CustomFieldDefinition::create([
            ...$validated,
            'entity_type' => 'student',
            'field_key' => Str::slug($validated['label'], '_').'_'.random_int(100, 999),
            'sort_order' => CustomFieldDefinition::where('entity_type', 'student')->count() + 1,
        ]);

        return response()->json(['message' => 'Custom field added.', 'data' => $field], 201);
    }

    public function toggleCustomField(int $id): JsonResponse
    {
        $field = CustomFieldDefinition::findOrFail($id);
        $field->update(['is_enabled' => !$field->is_enabled]);

        return response()->json(['message' => 'Custom field updated.', 'data' => $field]);
    }
}
