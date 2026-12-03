<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\GuardianParent;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeAgreement;
use App\Services\AuditLogService;
use App\Services\FeeCalculationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function __construct(
        private readonly FeeCalculationService $feeCalc,
        private readonly AuditLogService $audit
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $query = Student::with(['branch', 'currentEnrollment', 'currentFeeAgreement', 'parents']);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        if ($status = $request->query('admission_status')) {
            $query->where('admission_status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('admission_no', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function searchParents(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $parents = GuardianParent::with('students:id,full_name,admission_no')
            ->where('father_name', 'like', "%{$q}%")
            ->orWhere('father_phone', 'like', "%{$q}%")
            ->orWhere('father_cnic', 'like', "%{$q}%")
            ->limit(10)
            ->get();

        return response()->json(['data' => $parents]);
    }

    public function store(Request $request): JsonResponse
    {
        $institution = app('current_institution');
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));

        // Enforce branch belongs to institution
        Branch::where('id', $branchId)->firstOrFail();

        $validated = $request->validate([
            'is_draft' => ['boolean'],
            'full_name' => ['required', 'string', 'max:160'],
            'admission_no' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', 'in:male,female,other'],
            'dob' => ['nullable', 'date'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'b_form' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'current_address' => ['nullable', 'string'],
            'permanent_address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'emergency_contact' => ['nullable', 'string', 'max:40'],
            'existing_parent_id' => ['nullable', 'integer'],
            'parent.father_name' => ['required_without:existing_parent_id', 'string', 'max:150'],
            'parent.father_phone' => ['required_without:existing_parent_id', 'string', 'max:40'],
            'parent.father_cnic' => ['nullable', 'string', 'max:30'],
            'parent.father_occupation' => ['nullable', 'string', 'max:120'],
            'parent.mother_name' => ['nullable', 'string', 'max:150'],
            'parent.email' => ['nullable', 'email', 'max:180'],
            'academic.academic_year_id' => ['nullable', 'integer'],
            'academic.class_id' => ['nullable', 'integer'],
            'academic.section_id' => ['nullable', 'integer'],
            'academic.course_id' => ['nullable', 'integer'],
            'academic.batch_id' => ['nullable', 'integer'],
            'academic.roll_no' => ['nullable', 'string', 'max:40'],
            'fee.admission_fee' => ['numeric', 'min:0'],
            'fee.monthly_fee' => ['numeric', 'min:0'],
            'fee.annual_fee' => ['numeric', 'min:0'],
            'fee.exam_fee' => ['numeric', 'min:0'],
            'fee.transport_fee' => ['numeric', 'min:0'],
            'fee.lab_fee' => ['numeric', 'min:0'],
            'fee.library_fee' => ['numeric', 'min:0'],
            'fee.sports_fee' => ['numeric', 'min:0'],
            'fee.other_charges_json' => ['nullable', 'array'],
            'fee.discount_type' => ['in:fixed,percent'],
            'fee.discount_value' => ['numeric', 'min:0'],
            'fee.scholarship_amount' => ['numeric', 'min:0'],
            'fee.late_fine_amount' => ['numeric', 'min:0'],
            'fee.installments_count' => ['integer', 'min:1', 'max:12'],
            'fee.due_day' => ['integer', 'min:1', 'max:28'],
            'fee.first_billing_date' => ['nullable', 'date'],
            'fee.effective_date' => ['required', 'date'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        // Enforce required custom fields when not saving as draft
        if (empty($validated['is_draft'])) {
            $requiredDefs = CustomFieldDefinition::where('entity_type', 'student')
                ->where('is_enabled', true)
                ->where('is_required', true)
                ->get();
            $submittedCustom = $validated['custom_fields'] ?? [];
            foreach ($requiredDefs as $def) {
                if (empty($submittedCustom[$def->field_key])) {
                    return response()->json([
                        'message' => "Custom field '{$def->label}' is required.",
                        'errors' => ["custom_fields.{$def->field_key}" => ["{$def->label} is required."]],
                    ], 422);
                }
            }
        }

        $student = DB::transaction(function () use ($validated, $institution, $branchId, $request) {
            $admissionNo = $validated['admission_no'] ?: ('ADM-'.date('Y').'-'.random_int(1000, 9999));

            $student = Student::create([
                'branch_id' => $branchId,
                'admission_no' => $admissionNo,
                'full_name' => $validated['full_name'],
                'gender' => $validated['gender'],
                'dob' => $validated['dob'] ?? null,
                'blood_group' => $validated['blood_group'] ?? null,
                'b_form' => $validated['b_form'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'current_address' => $validated['current_address'] ?? null,
                'permanent_address' => $validated['permanent_address'] ?? null,
                'city' => $validated['city'] ?? null,
                'emergency_contact' => $validated['emergency_contact'] ?? null,
                'admission_status' => !empty($validated['is_draft']) ? 'pending' : 'enrolled',
                'is_draft' => !empty($validated['is_draft']),
                'is_active' => empty($validated['is_draft']),
                'admission_date' => Carbon::now()->toDateString(),
            ]);

            if (!empty($validated['existing_parent_id'])) {
                $parent = GuardianParent::findOrFail($validated['existing_parent_id']);
            } else {
                $parent = GuardianParent::create($validated['parent']);
            }

            DB::table('student_parents')->insert([
                'institution_id' => $institution->id,
                'student_id' => $student->id,
                'parent_id' => $parent->id,
                'relationship' => 'Father',
                'is_primary' => true,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            if (!empty($validated['academic'])) {
                StudentEnrollment::create([
                    'branch_id' => $branchId,
                    'student_id' => $student->id,
                    ...$validated['academic'],
                    'status' => 'active',
                    'effective_from' => Carbon::now()->toDateString(),
                ]);
            }

            // Server-side authoritative fee calculation (never trust frontend totals)
            $feeData = $validated['fee'];
            $totals = $this->feeCalc->computeTotals($feeData);

            StudentFeeAgreement::create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                ...$feeData,
                ...$totals,
                'is_current' => true,
            ]);

            foreach (($validated['custom_fields'] ?? []) as $fieldKey => $val) {
                $def = CustomFieldDefinition::where('entity_type', 'student')->where('field_key', $fieldKey)->first();
                if ($def) {
                    CustomFieldValue::create([
                        'definition_id' => $def->id,
                        'entity_id' => $student->id,
                        'value' => is_array($val) ? json_encode($val) : (string) $val,
                    ]);
                }
            }

            $this->audit->record('create', 'Student', $student->id, null, $student->toArray(), $institution->id, $branchId, $request);

            return $student;
        });

        return response()->json([
            'message' => 'Student registration saved.',
            'data' => $student->load(['branch', 'parents', 'currentEnrollment', 'currentFeeAgreement']),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $student = Student::with([
            'branch',
            'parents.students:id,full_name,admission_no',
            'enrollments',
            'feeAgreements',
            'documents',
        ])->findOrFail($id);

        return response()->json(['data' => $student]);
    }

    public function transfer(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'course_id' => ['nullable', 'integer'],
            'batch_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        Branch::where('id', $validated['branch_id'])->firstOrFail();

        DB::transaction(function () use ($student, $validated, $request) {
            StudentEnrollment::where('student_id', $student->id)
                ->where('status', 'active')
                ->update(['status' => 'transferred', 'effective_to' => Carbon::now()->toDateString()]);

            StudentEnrollment::create([
                'branch_id' => $validated['branch_id'],
                'student_id' => $student->id,
                'class_id' => $validated['class_id'] ?? null,
                'section_id' => $validated['section_id'] ?? null,
                'course_id' => $validated['course_id'] ?? null,
                'batch_id' => $validated['batch_id'] ?? null,
                'status' => 'active',
                'effective_from' => Carbon::now()->toDateString(),
                'notes' => $validated['notes'] ?? 'Transferred',
            ]);

            $student->update(['branch_id' => $validated['branch_id']]);
            $this->audit->record('update', 'StudentTransfer', $student->id, null, $validated, $student->institution_id, $validated['branch_id'], $request);
        });

        return response()->json(['message' => 'Student transferred while preserving historical records.', 'data' => $student->fresh()]);
    }

    public function bulkImportPreview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
        ]);

        $preview = [];
        $seenAdmissions = [];

        foreach ($validated['rows'] as $idx => $row) {
            $errors = [];
            if (empty($row['full_name'])) {
                $errors[] = 'Missing full_name';
            }
            if (empty($row['father_phone'])) {
                $errors[] = 'Missing father_phone';
            }
            if (!empty($row['admission_no'])) {
                if (in_array($row['admission_no'], $seenAdmissions, true) || Student::where('admission_no', $row['admission_no'])->exists()) {
                    $errors[] = 'Duplicate admission_no';
                }
                $seenAdmissions[] = $row['admission_no'];
            }

            $preview[] = [
                'row_number' => $idx + 1,
                'data' => $row,
                'valid' => count($errors) === 0,
                'errors' => $errors,
            ];
        }

        return response()->json(['data' => $preview]);
    }
}
