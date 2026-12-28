<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithEtag;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Attendance\StaffAttendance;
use App\Models\Communication\Notice;
use App\Models\Employee;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Dashboard\DashboardMetrics;
use App\Modules\Portal\PortalData;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Owner / admin app: the school at a glance, students, staff, fees and
 * notices. Everything is behind the same permissions and plan modules as the
 * website, and only shows what a phone screen needs (no CNICs, salaries or
 * bank details).
 */
class AdminController extends Controller
{
    use RespondsWithEtag;

    private const FILES = 'api.v1.files.show';

    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function dashboard(Request $request, DashboardMetrics $metrics, SubscriptionService $subscriptions): JsonResponse
    {
        $u = $request->user();
        abort_if($u->isPortalUser(), 403, 'This screen is for school staff.');
        $school = $this->tenant->require();
        $session = AcademicSession::current();
        $can = fn (string ...$p) => $u->hasAnyPermission($p);
        $today = LocalDate::today();

        return $this->etagJson($request, [
            'date' => $today->toDateString(),
            'branch' => $this->branch->get()?->only(['id', 'name']),
            'session' => $session?->only(['id', 'name']),
            'stats' => array_filter([
                'students' => $can('students.view') ? Student::query()->where('status', 'active')->count() : null,
                'admissions_month' => $can('students.view') ? Student::query()->whereBetween('admission_date', [$today->startOfMonth()->toDateString(), $today->toDateString()])->count() : null,
                'staff' => $can('employees.view') ? Employee::query()->active()->count() : null,
            ], fn ($v) => $v !== null),
            'attendance' => $metrics->attendanceToday($u, $session),
            'fees' => $metrics->feesSummary($u),
            'hand_ins_waiting' => $school->hasModule('homework') && $can('homework.view', 'homework.create') ? HomeworkSubmission::query()->whereIn('status', [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED])->count() : null,
            'subscription' => $subscriptions->stateFor($school)->toArray(),
            'can' => [
                'students' => $can('students.view'),
                'staff' => $can('employees.view'),
                'attendance' => $school->hasModule('attendance') && $can('attendance.view', 'attendance.mark', 'attendance.mark_all'),
                'mark_attendance' => $school->hasModule('attendance') && $can('attendance.mark', 'attendance.mark_all'),
                'fees' => $school->hasModule('fees') && $can('fees.view', 'fees.collect', 'fees.reports'),
                'notices' => $school->hasModule('communication') && $can('notices.view', 'notices.create'),
                'post_notice' => $school->hasModule('communication') && $can('notices.create'),
            ],
        ]);
    }

    /** Search students by name, admission number, father's name or phone (25 at a time). */
    public function students(Request $request): JsonResponse
    {
        $session = AcademicSession::current();
        $term = trim((string) $request->query('q'));
        $digits = preg_replace('/\D/', '', $term);
        // Searching also finds who left (to re-admit, or to receive an old fee), after everyone who is here.
        $q = Student::query()->when($term === '', fn ($x) => $x->where('students.status', 'active'))
            ->leftJoin('student_enrollments as e', fn ($j) => $j->on('e.student_id', '=', 'students.id')->where('e.status', 'active')->where('e.session_id', $session?->id ?? 0))
            ->leftJoin('classes as c', 'c.id', '=', 'e.class_id')->leftJoin('sections as s', 's.id', '=', 'e.section_id')
            ->when($term !== '', fn ($x) => $x->where(fn ($w) => $w->where('students.name', 'like', "%{$term}%")->orWhere('students.admission_no', 'like', "%{$term}%")->orWhere('students.father_name', 'like', "%{$term}%")
                ->when(strlen($digits) >= 4, fn ($p) => $p->orWhere('students.phone', 'like', '%'.substr($digits, -7).'%')
                    // Parents' numbers too: the office usually knows the father's phone.
                    ->orWhereExists(fn ($g) => $g->selectRaw('1')->from('guardian_student')->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
                        ->whereColumn('guardian_student.student_id', 'students.id')->where('guardians.phone', 'like', '%'.substr($digits, -7).'%')))))
            ->when($request->integer('class_id'), fn ($x, $c) => $x->where('e.class_id', $c))
            ->when($request->integer('section_id'), fn ($x, $s) => $x->where('e.section_id', $s))
            ->orderByRaw("students.status = 'active' desc")->orderBy('c.numeric_level')->orderBy('s.name')->orderBy('e.roll_no')->orderBy('students.name')
            ->select(['students.id', 'students.name', 'students.admission_no', 'students.father_name', 'students.phone', 'students.photo_file_id', 'students.status', 'c.name as class_name', 's.name as section_name', 'e.roll_no']);
        $page = $q->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'father_name' => $s->father_name,
                'class' => $this->placeOf($s->status, trim(($s->class_name ?? '').' '.($s->section_name ?? '')) ?: null), 'roll_no' => $s->roll_no,
                'photo' => $s->photo_file_id && $s->photo ? route(self::FILES, ['uuid' => $s->photo->uuid]) : null,
            ])->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'total' => $page->total(),
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])->values()])->values(),
        ]);
    }

    /** One student: contacts, this month's attendance, fees and the latest result. */
    public function student(Request $request, Student $student, PortalData $data, AttendanceService $attendance): JsonResponse
    {
        $school = $this->tenant->require();
        $u = $request->user();
        $student->load(['guardians', 'currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name']);
        $e = $student->currentEnrollment;
        $today = LocalDate::today();
        $seeFees = $school->hasModule('fees') && $u->hasAnyPermission(['fees.view', 'fees.collect', 'fees.reports']);

        return response()->json([
            'id' => $student->id, 'name' => $student->name, 'admission_no' => $student->admission_no, 'father_name' => $student->father_name,
            'gender' => $student->gender, 'date_of_birth' => $student->date_of_birth?->toDateString(), 'admission_date' => $student->admission_date?->toDateString(),
            'class' => $this->placeOf($student->status, $e ? trim(($e->schoolClass?->name ?? '').' '.($e->section?->name ?? '')) : null), 'roll_no' => $e?->status === 'active' ? $e->roll_no : null,
            'phone' => PhoneNumber::display($student->phone), 'address' => $student->address,
            'photo' => $student->photo_file_id && $student->photo ? route(self::FILES, ['uuid' => $student->photo->uuid]) : null,
            'guardians' => $student->guardians->map(fn ($g) => ['name' => $g->name, 'relation' => $g->pivot->relation ?? $g->relation, 'phone' => PhoneNumber::display($g->phone), 'alt_phone' => PhoneNumber::display($g->alt_phone), 'primary' => (bool) $g->pivot->is_primary])->values(),
            'emergency' => $student->emergency_contact_phone ? ['name' => $student->emergency_contact_name, 'phone' => PhoneNumber::display($student->emergency_contact_phone)] : null,
            'attendance' => $school->hasModule('attendance') ? $attendance->studentTotals($student->id, $today->startOfMonth()->toDateString(), $today->toDateString()) : null,
            'fees' => $seeFees ? $data->feeTotals($student) : null,
            'open_invoices' => $seeFees ? FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $student->id)->open()->orderBy('due_date')->limit(12)->get()
                ->map(fn ($i) => ['invoice_no' => $i->invoice_no, 'title' => $i->title, 'due_date' => $i->due_date?->toDateString(), 'balance' => $i->balance(), 'overdue' => $i->due_date && $i->due_date->lt($today)])->values() : [],
            'result' => $school->hasModule('exams') ? (($r = $data->publishedResults($student)->first()) ? ['exam' => $r->exam->name, 'percentage' => $r->percentage, 'grade' => $r->grade, 'result' => $r->result, 'position' => $r->position_class] : null) : null,
        ]);
    }

    /** The class, or in its place that the student is not here. */
    private function placeOf(string $status, ?string $class): ?string
    {
        return match ($status) {
            'active' => $class,
            'inactive' => trim("{$class} (inactive)"),
            'graduated' => 'Passed out',
            default => 'Left the school',
        };
    }

    /** Staff list with phone and today's attendance mark. */
    public function staff(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        $rows = Employee::query()->active()
            ->when($term !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('designation', 'like', "%{$term}%")->orWhere('employee_no', 'like', "%{$term}%")))
            ->orderByDesc('is_teacher')->orderBy('name')->limit(200)->get(['id', 'employee_no', 'name', 'designation', 'department', 'phone', 'is_teacher']);
        $marks = $this->tenant->require()->hasModule('attendance') && $request->user()->hasAnyPermission(['staff_attendance.view', 'staff_attendance.mark'])
            ? StaffAttendance::query()->whereDate('date', LocalDate::today()->toDateString())->whereIn('employee_id', $rows->pluck('id'))->pluck('status', 'employee_id') : collect();

        return $this->etagJson($request, ['data' => $rows->map(fn ($e) => [
            'id' => $e->id, 'name' => $e->name, 'employee_no' => $e->employee_no, 'designation' => $e->designation ?: ($e->is_teacher ? 'Teacher' : null),
            'department' => $e->department, 'phone' => PhoneNumber::display($e->phone), 'today' => $marks[$e->id] ?? null,
        ])->values()]);
    }

    /** Today's receipts and students with overdue fees (biggest first). */
    public function fees(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $today = LocalDate::today();
        $payments = FeePayment::query()->where('status', 'valid')->whereDate('paid_on', $today->toDateString())->with('student:id,name,admission_no')->latest('id')->limit(200)->get()
            ->groupBy('receipt_group')->map(fn ($g) => ['receipt_no' => $g->first()->receipt_no, 'student' => $g->pluck('student.name')->unique()->implode(', '), 'amount' => round((float) $g->sum('amount'), 2), 'method' => FeePayment::METHODS[$g->first()->method] ?? $g->first()->method, 'at' => $g->first()->created_at?->toIso8601String()])->values();

        $overdue = FeeInvoice::query()->open()->whereDate('due_date', '<', $today->toDateString())
            ->selectRaw('student_id, sum(total - paid) as balance, min(due_date) as oldest, count(*) as invoices')->groupBy('student_id')
            ->orderByDesc('balance')->limit(60)->get();
        $students = Student::query()->withoutGlobalScope('branch')->whereIn('id', $overdue->pluck('student_id'))->with(['guardians', 'currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])->get()->keyBy('id');

        return $this->etagJson($request, [
            'summary' => $metrics->feesSummary($request->user()),
            'today' => $payments,
            'overdue' => $overdue->map(function ($r) use ($students) {
                $s = $students->get($r->student_id);
                $g = $s?->primaryGuardian();

                return [
                    'student_id' => $r->student_id, 'name' => $s?->name, 'admission_no' => $s?->admission_no,
                    'class' => $s?->currentEnrollment ? trim(($s->currentEnrollment->schoolClass?->name ?? '').' '.($s->currentEnrollment->section?->name ?? '')) : null,
                    'balance' => round((float) $r->balance, 2), 'oldest_due' => substr((string) $r->oldest, 0, 10), 'invoices' => (int) $r->invoices,
                    'guardian' => $g?->name, 'phone' => PhoneNumber::display($g?->phone ?: $s?->phone),
                ];
            })->values(),
        ]);
    }

    /** Notices for staff (scheduled and expired ones too, for those who manage them). */
    public function notices(Request $request): JsonResponse
    {
        $u = $request->user();
        $manage = $u->is_owner || $u->hasAnyPermission(['notices.create', 'notices.edit', 'notices.delete']);
        $today = LocalDate::today()->toDateString();
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->get(['id', 'name']);
        $rows = Notice::query()->forBranch($this->branch->id())->with(['attachment:id,uuid,original_name,mime', 'author:id,name'])
            ->when(! $manage, fn ($x) => $x->live())
            ->orderByDesc('is_pinned')->orderByDesc('publish_on')->orderByDesc('id')->limit(60)->get();

        return $this->etagJson($request, [
            'data' => $rows->map(fn (Notice $n) => [
                'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'audience' => $n->audience, 'audience_label' => Notice::AUDIENCES[$n->audience] ?? $n->audience,
                'classes' => $classes->whereIn('id', $n->class_ids ?? [])->pluck('name')->values(), 'pinned' => (bool) $n->is_pinned,
                'publish_on' => $n->publish_on->toDateString(), 'expires_on' => $n->expires_on?->toDateString(),
                'state' => $n->publish_on->toDateString() > $today ? 'scheduled' : ($n->expires_on && $n->expires_on->toDateString() < $today ? 'expired' : 'live'),
                'author' => $n->author?->name,
                'attachments' => $n->attachment ? [['name' => $n->attachment->original_name, 'url' => route(self::FILES, ['uuid' => $n->attachment->uuid]), 'mime' => $n->attachment->mime]] : [],
            ])->values(),
            'audiences' => collect(Notice::AUDIENCES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'classes' => $classes->map->only(['id', 'name'])->values(),
            'today' => $today,
            'can' => ['create' => $u->is_owner || $u->hasPermission('notices.create'), 'delete' => $u->is_owner || $u->hasPermission('notices.delete')],
        ]);
    }
}
