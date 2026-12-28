<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Files\FileStorage;
use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\StudentAttendance;
use App\Models\Exams\ExamResult;
use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Fees\Scholarship;
use App\Models\Fees\StudentFeeHistory;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\Students\StudentDocument;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Students\AdmissionPrefix;
use App\Modules\Students\AdmissionService;
use App\Modules\Students\FamilyService;
use App\Modules\Students\FeeProfileService;
use App\Modules\Students\Readmission;
use App\Modules\Students\RollNumbers;
use App\Modules\Students\StudentLifecycle;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch, private FamilyService $families) {}

    public function index(Request $request, PlanLimits $limits): Response
    {
        $f = [
            'search' => trim((string) $request->query('search', '')),
            'status' => (string) $request->query('status', 'active'),
            'class' => $request->integer('class') ?: null,
            'section' => $request->integer('section') ?: null,
            'gender' => $request->query('gender') ?: null,
        ];
        $session = AcademicSession::current();
        $u = $request->user();

        $items = $this->filtered($f, $session)
            ->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name', 'photo:id,uuid', 'guardians' => fn ($q) => $q->select('guardians.id', 'guardians.name', 'guardians.phone', 'guardians.relation')])
            ->paginate(25)->withQueryString()
            ->through(fn (Student $s) => $this->row($s));

        return Inertia::render('tenant/students/index', [
            'items' => $items,
            'filters' => $f,
            'classes' => $this->classOptions(),
            'counts' => Student::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'usage' => $limits->usage($this->tenant->require())['students'],
            'session' => $session?->only(['id', 'name']),
            'can' => ['create' => $u->hasPermission('students.create'), 'import' => $u->hasPermission('students.import'), 'export' => $u->hasPermission('students.export'), 'idCards' => $u->hasPermission('students.id_cards'), 'promote' => $u->hasPermission('students.promote')],
        ]);
    }

    /** The admission form. The app (GET /api/v1/admin/students/new) gets the same options as JSON. */
    public function create(Request $request, FeeProfileService $fees, InstitutionSettings $settings, PlanLimits $limits, AdmissionPrefix $prefix): Response|JsonResponse
    {
        $session = AcademicSession::current();
        $numbering = $prefix->state($this->tenant->require());
        $sibling = $request->integer('sibling') ? Student::query()->withoutGlobalScope('branch')->with('guardians')->find($request->integer('sibling')) : null;

        return $this->respondPage($request, 'tenant/students/form', [
            'student' => null,
            'session' => $session?->only(['id', 'name']),
            'classes' => $this->classOptions(),
            'feeHeads' => $this->tenant->require()->hasModule('fees') ? $fees->heads() : [],
            'classDefaults' => $session ? $this->classDefaultsMap($session->id) : (object) [],
            'family' => $sibling ? ['guardian_ids' => $sibling->guardians->pluck('id'), 'guardians' => $sibling->guardians->map(fn (Guardian $g) => $this->families->guardianPayload($g)), 'children' => [$this->families->childPayload($sibling->load('currentEnrollment'))], 'address' => $sibling->address, 'city' => $sibling->city] : null,
            'settings' => ['admission_prefix' => $numbering['prefix']] + $settings->all($this->tenant->require())['students'],
            'admissionPrefix' => $numbering,
            'usage' => $limits->usage($this->tenant->require())['students'],
            'canSeeMedical' => $request->user()->hasPermission('students.medical.view'),
        ]);
    }

    /** Admits a student. The app posts here too (POST /api/v1/admin/students): same rules and checks. */
    public function store(Request $request, AdmissionService $admissions, InstitutionSettings $settings, FileStorage $files): RedirectResponse|JsonResponse
    {
        $requirePhoto = (bool) ($settings->all($this->tenant->require())['students']['require_photo'] ?? false);
        $request->validate(['photo' => [$requirePhoto ? 'required' : 'nullable', 'file', 'image', 'max:2048']], ['photo.required' => 'A photo is required for admission (see Settings → Students).']);
        $data = StudentRules::validate($request);
        $this->assertSectionInBranch((int) $data['section_id']);
        $this->guardAgainstDuplicate($data, $request->boolean('confirm_duplicate'));
        $student = $admissions->admit($data, $request->user());
        if ($request->hasFile('photo')) {
            $student->forceFill(['photo_file_id' => $files->store($request->file('photo'), 'image', 'photo')->id])->save();
        }
        $message = "{$student->name} admitted · Admission no. {$student->admission_no}.";
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $student->load('currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name');
            $e = $student->currentEnrollment;

            return $this->respondDone($request, $message, ['student' => [
                'id' => $student->id, 'name' => $student->name, 'admission_no' => $student->admission_no,
                'class' => $e ? trim(($e->schoolClass?->name ?? '').' '.($e->section?->name ?? '')) : null, 'roll_no' => $e?->roll_no,
            ]], status: 201);
        }
        $this->toast($message);

        return $request->boolean('add_another')
            ? redirect()->route('tenant.students.create', ['institution' => $this->tenant->require()->slug, 'sibling' => $request->boolean('add_sibling') ? $student->id : null])
            : redirect()->route('tenant.students.show', ['institution' => $this->tenant->require()->slug, 'student' => $student->id]);
    }

    /**
     * Stops the same child being admitted twice: a B-Form already on file is
     * always refused; the same name + father's name (+ date of birth when given)
     * needs an explicit "admit anyway" (twins or common names do happen).
     *
     * @param  array<string, mixed>  $data
     */
    private function guardAgainstDuplicate(array $data, bool $confirmed): void
    {
        $readmission = app(Readmission::class);
        $u = request()->user();
        $label = fn (Student $s) => "{$s->name} (admission no. {$s->admission_no}, ".(Student::STATUSES[$s->status] ?? $s->status).')';
        // Someone who left: say so and lead to the record.
        $left = function (string $field, Student $s) use ($readmission, $u): \Throwable {
            $words = $readmission->describeLeft($s, $u->is_owner || $u->hasPermission('fees.view'));
            $errors = [$field => $words] + ($readmission->isInThisBranch($s) ? ['left_student' => (string) $s->id] : []);

            // For the app the words alone are the message, without Laravel's "(and 1 more error)".
            return request()->expectsJson() && ! request()->header('X-Inertia')
                ? new HttpResponseException(response()->json(['message' => $words, 'errors' => array_map(fn ($e) => [$e], $errors)], 422))
                : ValidationException::withMessages($errors);
        };

        if (! empty($data['b_form_no'])) {
            $same = Student::query()->withoutGlobalScope('branch')->where('b_form_no', $data['b_form_no'])->first();
            if ($same) {
                throw $readmission->hasLeft($same) ? $left('b_form_no', $same)
                    : ValidationException::withMessages(['b_form_no' => 'This B-Form number is already registered to '.$label($same).'. Open that student instead of admitting again.']);
            }
        }
        if ($confirmed) {
            return;
        }
        $same = $readmission->sameChild((string) $data['name'], (string) data_get($data, 'father.name', ''), $data['date_of_birth'] ?? null);
        if ($same) {
            throw $readmission->hasLeft($same) ? $left('duplicate', $same)
                : ValidationException::withMessages(['duplicate' => 'A student with the same name and father’s name is already admitted: '.$label($same).'. If this really is a different child, choose “Admit anyway”.']);
        }
    }

    public function show(Request $request, Student $student): Response
    {
        $u = $request->user();
        $student->load(['guardians', 'photo', 'documents.file', 'enrollments.schoolClass:id,name', 'enrollments.section:id,name', 'enrollments.session:id,name', 'branch:id,name', 'user:id,username,email,status']);
        $hasFees = $this->tenant->require()->hasModule('fees');

        return Inertia::render('tenant/students/show', [
            'student' => [
                ...$student->only(['id', 'admission_no', 'name', 'father_name', 'mother_name', 'gender', 'b_form_no', 'religion', 'blood_group', 'email', 'address', 'city', 'previous_school', 'emergency_contact_name', 'status']),
                'medical_notes' => $u->hasPermission('students.medical.view') ? $student->medical_notes : null,
                'phone' => PhoneNumber::display($student->phone),
                'emergency_contact_phone' => PhoneNumber::display($student->emergency_contact_phone),
                'date_of_birth' => $student->date_of_birth?->toDateString(),
                'age' => $student->date_of_birth?->age,
                'admission_date' => $student->admission_date->toDateString(),
                'left_on' => $student->left_on?->toDateString(),
                'photo' => $student->photoUrl(),
                'branch' => $student->branch?->name,
                'login' => $student->user ? ['username' => $student->user->username ?? $student->user->email, 'status' => $student->user->status] : null,
            ],
            'current' => ($e = $student->enrollments->first(fn ($e) => $e->status === 'active')) ? ['id' => $e->id, 'session' => $e->session?->name, 'class' => $e->schoolClass?->name, 'section' => $e->section?->name, 'class_id' => $e->class_id, 'section_id' => $e->section_id, 'roll_no' => $e->roll_no] : null,
            'enrollments' => $student->enrollments->map(fn (StudentEnrollment $e) => ['id' => $e->id, 'session' => $e->session?->name, 'class' => $e->label(), 'roll_no' => $e->roll_no, 'status' => $e->status, 'enrolled_on' => $e->enrolled_on?->toDateString(), 'left_on' => $e->left_on?->toDateString()]),
            'guardians' => $student->guardians->map(fn (Guardian $g) => [...$this->families->guardianPayload($g), 'link_relation' => $g->pivot->relation, 'is_primary' => (bool) $g->pivot->is_primary, 'email' => $g->email, 'alt_phone' => PhoneNumber::display($g->alt_phone), 'children' => $g->students()->count()]),
            'siblings' => $this->families->siblingsOf($student),
            'documents' => $student->documents->map(fn (StudentDocument $d) => ['id' => $d->id, 'title' => $d->title, 'type' => $d->type, 'url' => $d->file ? route('files.show', ['uuid' => $d->file->uuid]) : null, 'mime' => $d->file?->mime, 'size' => $d->file?->size_bytes, 'created_at' => $d->created_at?->toIso8601String()]),
            'documentTypes' => StudentDocument::TYPES,
            'fees' => $hasFees ? $student->feeProfiles()->with('head:id,name,code,frequency')->get()->sortBy(fn ($p) => $p->head?->name)->values()->map(fn (StudentFeeProfile $p) => [
                'id' => $p->id, 'fee_head_id' => $p->fee_head_id, 'head' => $p->head?->name, 'frequency' => $p->head?->frequency, 'amount' => (float) $p->amount,
                'discount_type' => $p->discount_type, 'discount_value' => (float) $p->discount_value, 'discount_reason' => $p->discount_reason, 'discount' => $p->discountLabel(), 'net' => $p->net(), 'effective_from' => $p->effective_from?->toDateString(),
            ]) : null,
            'feeHistory' => $hasFees && $u->hasPermission('fees.view') ? StudentFeeHistory::query()->where('student_id', $student->id)->with(['head:id,name', 'user:id,name'])->latest('created_at')->latest('id')->limit(50)->get()->map(fn (StudentFeeHistory $h) => [
                'id' => $h->id, 'head' => $h->head?->name, 'old_amount' => $h->old_amount !== null ? (float) $h->old_amount : null, 'new_amount' => (float) $h->new_amount,
                'old_discount' => $h->old_discount, 'new_discount' => $h->new_discount, 'effective_from' => $h->effective_from?->toDateString(), 'reason' => $h->reason, 'by' => $h->user?->name, 'created_at' => $h->created_at?->toIso8601String(),
            ]) : [],
            'feeHeads' => $hasFees ? app(FeeProfileService::class)->heads() : [],
            'ledger' => $hasFees && ($u->is_owner || $u->hasPermission('fees.view')) ? $this->ledger($student) : null,
            'attendance' => $this->attendanceSummary($request, $student),
            'results' => $this->resultHistory($request, $student),
            'history' => $student->history()->with('user:id,name')->get()->map(fn ($h) => ['id' => $h->id, 'action' => $h->action, 'details' => $h->details, 'reason' => $h->reason, 'effective_on' => $h->effective_on?->toDateString(), 'by' => $h->user?->name]),
            'readmit' => app(Readmission::class)->state($student, $u->is_owner || $u->hasPermission('fees.view')),
            'classes' => $this->classOptions(),
            'transferBranches' => $this->transferTargets(),
            'can' => [
                'edit' => $u->hasPermission('students.edit'), 'delete' => $u->hasPermission('students.delete'), 'documents' => $u->hasPermission('students.documents'),
                'withdraw' => $u->hasPermission('students.withdraw'), 'transfer' => $u->hasPermission('students.transfer'), 'fees' => $hasFees && $u->hasPermission('students.fee_profile.edit'),
                'idCard' => $u->hasPermission('students.id_cards'), 'logins' => $u->hasPermission('users.create'), 'resetLogins' => $u->hasPermission('users.edit') || $u->hasPermission('users.reset_password'), 'create' => $u->hasPermission('students.create'),
            ],
        ]);
    }

    public function edit(Request $request, Student $student, InstitutionSettings $settings): Response
    {
        $student->load(['guardians', 'photo']);
        $by = fn (string $rel) => $student->guardians->first(fn ($g) => $g->pivot->relation === $rel);
        $person = fn (?Guardian $g, ?string $name) => ['name' => $g?->name ?? $name ?? '', 'phone' => PhoneNumber::display($g?->phone) ?? '', 'cnic' => $g?->cnic ?? '', 'occupation' => $g?->occupation ?? '', 'not_available' => $g === null && $name === null && $student->exists];

        return Inertia::render('tenant/students/form', [
            'student' => [
                ...$student->only(['id', 'name', 'gender', 'b_form_no', 'religion', 'blood_group', 'email', 'address', 'city', 'previous_school', 'emergency_contact_name', 'admission_no']),
                'medical_notes' => $request->user()->hasPermission('students.medical.view') ? $student->medical_notes : null,
                'phone' => PhoneNumber::display($student->phone) ?? '', 'emergency_contact_phone' => PhoneNumber::display($student->emergency_contact_phone) ?? '',
                'date_of_birth' => $student->date_of_birth?->toDateString(), 'admission_date' => $student->admission_date->toDateString(), 'photo' => $student->photoUrl(),
                'father' => $person($by('father'), $student->father_name), 'mother' => $person($by('mother'), $student->mother_name),
                'guardian' => ($g = $by('guardian')) ? ['name' => $g->name, 'relation_detail' => $g->relation_detail ?? '', 'phone' => PhoneNumber::display($g->phone) ?? '', 'cnic' => $g->cnic ?? '', 'occupation' => $g->occupation ?? ''] : null,
                'primary_contact' => $student->guardians->firstWhere('pivot.is_primary', true)?->pivot->relation,
                'family_guardian_ids' => $student->guardians->pluck('id'),
            ],
            'session' => null, 'classes' => [], 'feeHeads' => [], 'classDefaults' => (object) [], 'family' => null,
            'settings' => $settings->all($this->tenant->require())['students'], 'usage' => null,
            'canSeeMedical' => $request->user()->hasPermission('students.medical.view'),
        ]);
    }

    public function update(Request $request, Student $student, AdmissionService $admissions): RedirectResponse
    {
        $data = StudentRules::validate($request, $student);
        if (! $request->user()->hasPermission('students.medical.view')) {
            $data['medical_notes'] = $student->medical_notes; // can't see it, can't change it
        }
        $admissions->update($student, [...$data, 'admission_date' => $data['admission_date']]);
        $this->toast('Student saved.');

        return redirect()->route('tenant.students.show', ['institution' => $this->tenant->require()->slug, 'student' => $student->id]);
    }

    public function destroy(Request $request, Student $student): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:'.$student->admission_no]], ['confirm.in' => 'Type the admission number to confirm.']);
        $student->delete();
        $this->toast("{$student->name}'s record was removed. Use this only for records added by mistake — withdraw students who leave.");

        return redirect()->route('tenant.students.index', ['institution' => $this->tenant->require()->slug]);
    }

    public function photo(Request $request, Student $student, FileStorage $files): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'max:2048']]);
        $file = $files->store($request->file('photo'), 'image', 'photo');
        $student->forceFill(['photo_file_id' => $file->id])->save();
        $this->toast('Photo updated.');

        return back();
    }

    public function changeClass(Request $request, Student $student, StudentLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate(['section_id' => ['required', 'integer'], 'roll_no' => ['nullable', 'integer', 'min:1', 'max:9999']]);
        $section = $this->assertSectionInBranch((int) $data['section_id']);
        $lifecycle->changeSection($student, $section, $data['roll_no'] ?? null, $request->user());
        $this->toast('Class and roll number updated.');

        return back();
    }

    /** A student who left comes back: same admission number, or as a new admission. */
    public function readmit(Request $request, Student $student, Readmission $readmission): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'number' => ['required', Rule::in(['same', 'new'])],
            'roll_no' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalDate::today()->toDateString()],
        ], ['section_id.required' => 'Choose the class and section.']);
        $s = $readmission->readmit($student, $this->assertSectionInBranch((int) $data['section_id']), $data['number'], $data['roll_no'] ?? null, $data['reason'], $data['date'], $request->user());

        return $this->respondDone($request, "{$s->name} is back · Admission no. {$s->admission_no}.");
    }

    /** What the app's Re-admit box needs; readmit is null when there is nothing to do. */
    public function readmitOptions(Request $request, Student $student, Readmission $readmission): JsonResponse
    {
        $u = $request->user();
        $state = $readmission->state($student, $u->is_owner || $u->hasPermission('fees.view'));

        return response()->json(['readmit' => $state, 'classes' => $state ? $this->classOptions() : []]);
    }

    /** Families matching a search (sibling linking on the admission form). */
    public function familySearch(Request $request): JsonResponse
    {
        return response()->json(['families' => $this->families->search((string) $request->query('q', ''))]);
    }

    public function nextRoll(Request $request, RollNumbers $rolls): JsonResponse
    {
        $session = AcademicSession::current();
        $section = $request->integer('section') ? Section::query()->whereKey($request->integer('section'))->whereHas('schoolClass')->first() : null;

        return response()->json([
            'roll_no' => $session && $section ? $rolls->next($session->id, $section->id) : null,
            'strength' => $session && $section ? StudentEnrollment::query()->where('session_id', $session->id)->where('section_id', $section->id)->where('status', 'active')->count() : null,
            'capacity' => $section?->capacity,
        ]);
    }

    // ------------------------------------------------------------- helpers

    /** @param array<string, mixed> $f */
    public function filtered(array $f, ?AcademicSession $session): Builder
    {
        $search = $f['search'] ?? '';
        $phone = PhoneNumber::normalize($search);
        $digits = preg_replace('/\D/', '', $search);

        return Student::query()
            ->when(($f['status'] ?? 'all') !== 'all', fn ($q) => $q->where('status', $f['status']))
            ->when($f['gender'] ?? null, fn ($q, $g) => $q->where('gender', $g))
            ->when(($f['class'] ?? null) || ($f['section'] ?? null), fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('session_id', $session?->id)
                ->when($f['class'] ?? null, fn ($w, $c) => $w->where('class_id', $c))->when($f['section'] ?? null, fn ($w, $s) => $w->where('section_id', $s))))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search, $phone, $digits, $session) {
                $w->where('name', 'like', "%{$search}%")->orWhereAdmissionNo($search)->orWhere('father_name', 'like', "%{$search}%");
                if (strlen($digits) === 13) {
                    $w->orWhere('b_form_no', $digits);
                }
                if ($phone) {
                    $w->orWhere('phone', $phone)->orWhereHas('guardians', fn ($g) => $g->where('phone', $phone)->orWhere('alt_phone', $phone));
                }
                if (ctype_digit($search) && $session) {
                    $w->orWhereHas('enrollments', fn ($e) => $e->where('session_id', $session->id)->where('roll_no', (int) $search));
                }
            }))
            ->orderBy(
                StudentEnrollment::query()->select('class_id')->whereColumn('student_id', 'students.id')->where('session_id', $session?->id ?? 0)->limit(1)
            )->orderBy(StudentEnrollment::query()->select('roll_no')->whereColumn('student_id', 'students.id')->where('session_id', $session?->id ?? 0)->limit(1))
            ->orderBy('name');
    }

    /** @return array<string, mixed> */
    private function row(Student $s): array
    {
        $primary = $s->guardians->firstWhere('pivot.is_primary', true) ?? $s->guardians->first();

        return [
            'id' => $s->id, 'admission_no' => $s->admission_no, 'name' => $s->name, 'father_name' => $s->father_name, 'gender' => $s->gender, 'status' => $s->status,
            'class' => $s->currentEnrollment?->label(), 'roll_no' => $s->currentEnrollment?->roll_no,
            'contact' => $primary ? ['name' => $primary->name, 'relation' => $primary->pivot->relation, 'phone' => PhoneNumber::display($primary->phone)] : null,
            'photo' => $s->photo ? route('files.show', ['uuid' => $s->photo->uuid]) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function classOptions(): array
    {
        return SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name,capacity')->get()
            ->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->name, 'level' => $c->numeric_level, 'sections' => $c->sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'capacity' => $s->capacity])->values()])->all();
    }

    /** Invoices, receipts and scholarships for the profile's Fees tab. */
    private function ledger(Student $student): array
    {
        $invoices = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $student->id)->orderByDesc('due_date')->orderByDesc('id')->limit(60)->get();
        $payments = FeePayment::query()->withoutGlobalScope('branch')->where('student_id', $student->id)->orderByDesc('paid_on')->orderByDesc('id')->limit(40)->get();
        $u = request()->user();

        return [
            'balance' => round($invoices->sum(fn ($i) => $i->balance()), 2),
            'invoices' => $invoices->map(fn ($i) => ['id' => $i->id, 'invoice_no' => $i->invoice_no, 'title' => $i->title, 'due_date' => $i->due_date->toDateString(), 'total' => (float) $i->total, 'paid' => (float) $i->paid, 'balance' => $i->balance(), 'status' => $i->status, 'overdue' => in_array($i->status, ['unpaid', 'partial'], true) && $i->due_date->lt(LocalDate::today())]),
            'payments' => $payments->map(fn ($p) => ['receipt_no' => $p->receipt_no, 'receipt_group' => $p->receipt_group, 'paid_on' => $p->paid_on->toDateString(), 'amount' => (float) $p->amount, 'discount' => (float) $p->discount, 'method' => FeePayment::METHODS[$p->method] ?? $p->method, 'status' => $p->status]),
            'scholarships' => Scholarship::query()->whereIn('id', DB::table('student_scholarships')->where('student_id', $student->id)->pluck('scholarship_id'))->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'label' => $s->label()]),
            'availableScholarships' => Scholarship::query()->where('is_active', true)->orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'label' => $s->label()]),
            'can' => ['collect' => $u->is_owner || $u->hasPermission('fees.collect'), 'generate' => $u->is_owner || $u->hasPermission('fees.generate'), 'message' => $u->is_owner || $u->hasPermission('fees.message'), 'scholarship' => $u->is_owner || $u->hasAnyPermission(['fees.discount', 'students.fee_profile.edit'])],
        ];
    }

    /** Session attendance for the profile tab: totals, per month, recent absences. */
    /** Exam results across sessions (Examinations module). */
    private function resultHistory(Request $request, Student $student): ?array
    {
        $u = $request->user();
        if (! $this->tenant->require()->hasModule('exams') || ! ($u->is_owner || $u->hasAnyPermission(['exams.view', 'results.calculate', 'report_cards.print']))) {
            return null;
        }

        return ExamResult::query()->where('student_id', $student->id)
            ->with(['exam' => fn ($q) => $q->withoutGlobalScope('branch')->with('session:id,name')])
            ->get()->filter(fn ($r) => $r->exam !== null)
            ->sortByDesc(fn ($r) => ($r->exam->start_date?->toDateString() ?? '').sprintf('%010d', $r->exam_id))->values()
            ->map(fn ($r) => [
                'exam_id' => $r->exam_id, 'exam' => $r->exam->name, 'session' => $r->exam->session?->name, 'date' => $r->exam->start_date?->toDateString(),
                'published' => $r->exam->isPublished(), 'obtained' => $r->obtained, 'total' => $r->total, 'percentage' => $r->percentage, 'grade' => $r->grade,
                'result' => $r->result, 'position' => $r->position_class, 'branch_match' => (int) $r->exam->branch_id === (int) $student->branch_id,
            ])->all();
    }

    private function attendanceSummary(Request $request, Student $student): ?array
    {
        $institution = $this->tenant->require();
        if (! $institution->hasModule('attendance') || ! ($request->user()->is_owner || $request->user()->hasAnyPermission(['attendance.view', 'attendance.reports']))) {
            return null;
        }
        $session = AcademicSession::current();
        $from = $session?->starts_on ? CarbonImmutable::parse($session->starts_on)->toDateString() : null;
        $to = $session?->ends_on ? CarbonImmutable::parse($session->ends_on)->toDateString() : null;
        $records = StudentAttendance::query()->where('student_id', $student->id)->when($from, fn ($q) => $q->whereBetween('date', [$from, $to]))->orderBy('date')->get(['date', 'status', 'remark']);

        return [
            'session' => $session?->name,
            'totals' => AttendanceService::totals($records->countBy('status')->all()),
            'months' => $records->groupBy(fn ($r) => $r->date->format('Y-m'))->map(fn ($rows, $m) => ['month' => $m, ...AttendanceService::totals($rows->countBy('status')->all())])->values(),
            'recent' => $records->whereIn('status', ['absent', 'leave', 'late'])->sortByDesc('date')->take(15)->map(fn ($r) => ['date' => $r->date->toDateString(), 'status' => $r->status, 'remark' => $r->remark])->values(),
        ];
    }

    /** @return array<int, array<int, float>> class_id => [fee_head_id => amount] */
    private function classDefaultsMap(int $sessionId): array
    {
        $out = [];
        foreach (ClassFeeDefault::query()->where('session_id', $sessionId)->get() as $d) {
            $out[$d->class_id][$d->fee_head_id] = (float) $d->amount;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function transferTargets(): array
    {
        $current = $this->branch->id();

        return request()->user()->accessibleBranches()->where('id', '!=', $current)->get(['id', 'name'])->map(fn ($b) => [
            'id' => $b->id, 'name' => $b->name,
            'classes' => SchoolClass::query()->withoutGlobalScope('branch')->where('branch_id', $b->id)->where('status', 'active')->ordered()->with('sections:id,class_id,name')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()])->values(),
        ])->values()->all();
    }

    private function assertSectionInBranch(int $sectionId): Section
    {
        $section = Section::query()->whereKey($sectionId)->whereHas('schoolClass')->with('schoolClass')->first();
        if (! $section) {
            throw ValidationException::withMessages(['section_id' => 'Choose a class and section of this branch.']);
        }

        return $section;
    }
}
