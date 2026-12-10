<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Accounts\Expense;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\PeriodAttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Communication\Notice;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Models\Extras\Event;
use App\Models\Extras\Homework;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Exams\ExamService;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Institution dashboard. Widgets only appear for modules the plan includes and
 * the user may see; more widgets light up as later phases ship (students,
 * attendance, fees, exams).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant, BranchContext $branch, InstitutionSettings $settings): Response
    {
        $institution = $tenant->require();
        $user = $request->user();
        $can = fn (string ...$p) => $user->hasAnyPermission($p);
        $session = AcademicSession::current();
        $classIds = SchoolClass::query()->pluck('id');

        $seeStudents = $can('students.view');
        $stats = array_filter([
            'students' => $seeStudents ? Student::query()->where('status', 'active')->count() : null,
            'admissions' => $seeStudents ? Student::query()->whereBetween('admission_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count() : null,
            'staff' => $can('employees.view') ? Employee::query()->active()->count() : null,
            'teachers' => $can('employees.view') ? Employee::query()->active()->teachers()->count() : null,
            'classes' => $can('classes.view') ? $classIds->count() : null,
            'sections' => $can('sections.view', 'classes.view') ? Section::query()->whereIn('class_id', $classIds)->count() : null,
            'subjects' => $can('subjects.view') ? Subject::query()->count() : null,
            'users' => $can('users.view') ? User::query()->inCurrentTenant()->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])->where('status', 'active')->count() : null,
        ], fn ($v) => $v !== null);

        // Teachers' own schedule for today (from the timetable).
        $today = (int) now(config('taleem.timezone'))->isoWeekday();
        $employee = $user->employee;
        $mySchedule = $employee && $session
            ? TimetableEntry::query()->where('session_id', $session->id)->where('teacher_id', $employee->id)->where('day_of_week', $today)
                ->with(['period', 'subject:id,name', 'section.schoolClass:id,name'])->get()->sortBy(fn ($e) => $e->period?->sort_order)->values()
                ->map(fn ($e) => ['time' => substr((string) $e->period?->starts_at, 0, 5).'–'.substr((string) $e->period?->ends_at, 0, 5), 'subject' => $e->subject?->name, 'section' => $e->section?->label(), 'room' => $e->room, 'section_id' => $e->section_id, 'period_id' => $e->period_id,
                    'marked' => PeriodAttendanceSheet::query()->where('section_id', $e->section_id)->where('period_id', $e->period_id)->whereDate('date', LocalDate::today()->toDateString())->exists()])
            : null;

        // Setup checklist for owners/admins until the basics are in place.
        $setup = $can('settings.edit') ? [
            ['key' => 'profile', 'label' => 'Complete your institution profile', 'done' => filled($institution->phone) && filled($institution->address), 'href' => 'settings'],
            ['key' => 'logo', 'label' => 'Upload your logo', 'done' => filled($institution->logo_path), 'href' => 'settings/branding'],
            ['key' => 'session', 'label' => 'Create the academic session', 'done' => $session !== null, 'href' => 'academics/sessions'],
            ['key' => 'classes', 'label' => 'Add classes and sections', 'done' => $classIds->isNotEmpty(), 'href' => 'academics/classes'],
            ['key' => 'subjects', 'label' => 'Add subjects', 'done' => Subject::query()->exists(), 'href' => 'academics/subjects'],
            ['key' => 'staff', 'label' => 'Add teachers and staff', 'done' => Employee::query()->exists(), 'href' => 'staff'],
            ['key' => 'class_subjects', 'label' => 'Assign subjects and teachers to classes', 'done' => $session && ClassSubject::query()->where('session_id', $session->id)->exists(), 'href' => 'academics/class-subjects'],
            ['key' => 'periods', 'label' => 'Set the school day (periods)', 'done' => Period::query()->exists(), 'href' => 'academics/periods'],
            ['key' => 'timetable', 'label' => 'Build the timetable', 'done' => $session && TimetableEntry::query()->where('session_id', $session->id)->exists(), 'href' => 'academics/timetable'],
            ['key' => 'students', 'label' => 'Admit students (or import them from Excel)', 'done' => Student::query()->exists(), 'href' => 'students'],
            ['key' => 'users', 'label' => 'Give your staff their own accounts', 'done' => User::query()->inCurrentTenant()->where('is_owner', false)->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])->exists(), 'href' => 'users'],
        ] : null;

        // Students per class (boys / girls) for the current session; sections per class before any admissions.
        $classChart = [];
        $chartKind = 'sections';
        if ($seeStudents && $session && Student::query()->exists()) {
            $chartKind = 'students';
            $counts = StudentEnrollment::query()->where('student_enrollments.session_id', $session->id)->where('student_enrollments.status', 'active')
                ->join('students', 'students.id', '=', 'student_enrollments.student_id')->where('students.status', 'active')->whereNull('students.deleted_at')
                ->selectRaw('student_enrollments.class_id, students.gender, count(*) as c')->groupBy('student_enrollments.class_id', 'students.gender')->get();
            $classChart = SchoolClass::query()->ordered()->get(['id', 'name'])->map(fn ($c) => [
                'class' => $c->name,
                'boys' => (int) $counts->where('class_id', $c->id)->where('gender', 'male')->sum('c'),
                'girls' => (int) $counts->where('class_id', $c->id)->where('gender', '!=', 'male')->sum('c'),
            ])->values();
        } elseif ($can('classes.view')) {
            $classChart = SchoolClass::query()->ordered()->withCount('sections')->get()->map(fn ($c) => ['class' => $c->name, 'sections' => $c->sections_count])->values();
        }

        $activity = $can('audit.view') ? AuditLog::query()->forInstitution($institution->id)->latest('id')->limit(8)->get() : collect();
        $names = User::query()->inCurrentTenant()->whereIn('id', $activity->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        // Today's attendance (Attendance module).
        $attendanceToday = null;
        if ($institution->hasModule('attendance') && ($user->is_owner || $can('attendance.view', 'attendance.mark', 'attendance.mark_all', 'staff_attendance.view'))) {
            $day = LocalDate::today()->toDateString();
            $service = app(AttendanceService::class);
            $markable = $service->markableSectionIds($user, $session);
            $sectionIds = $markable ?? Section::query()->whereIn('class_id', $classIds)->pluck('id');
            // Only sections that actually have students to mark.
            $withStudents = $session ? StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')->whereIn('section_id', $sectionIds)
                ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')->where('status', 'active'))->distinct()->pluck('section_id') : collect();
            $sectionIds = $sectionIds->intersect($withStudents)->values();
            $sheets = AttendanceSheet::query()->whereDate('date', $day)->whereIn('section_id', $sectionIds)->get();
            $marked = $sheets->sum(fn ($s) => $s->total());
            $pending = Section::query()->whereIn('sections.id', $sectionIds->diff($sheets->pluck('section_id')))->with('schoolClass:id,name,numeric_level,sort_order')->get()
                ->sortBy(fn ($s) => [$s->schoolClass?->numeric_level, $s->schoolClass?->sort_order, $s->name])->take(8)->map(fn ($s) => ['id' => $s->id, 'label' => $s->label()])->values();
            $staffSeen = $user->is_owner || $can('staff_attendance.view');
            $staffRows = $staffSeen ? StaffAttendance::query()->whereDate('date', $day)->get(['status']) : collect();
            $attendanceToday = [
                'scope' => $markable === null ? 'all' : 'mine',
                'sections' => $sectionIds->count(), 'taken' => $sheets->count(),
                'present' => $sheets->sum('present') + $sheets->sum('late'), 'absent' => $sheets->sum('absent'), 'leave' => $sheets->sum('leave'),
                'percent' => $marked ? round(($sheets->sum('present') + $sheets->sum('late')) * 100 / $marked, 1) : null,
                'pending' => $pending,
                'staff' => $staffSeen && $staffRows->isNotEmpty() ? ['present' => $staffRows->whereIn('status', ['present', 'late', 'half_day'])->count(), 'total' => $staffRows->count()] : null,
            ];
        }

        // Fees (Fees & Accounts module).
        $feesSummary = null;
        if ($institution->hasModule('fees') && ($user->is_owner || $can('fees.view', 'fees.reports', 'fees.collect'))) {
            $day = LocalDate::today();
            $open = FeeInvoice::query()->open();
            $feesSummary = [
                'today' => (float) FeePayment::query()->where('status', 'valid')->whereDate('paid_on', $day->toDateString())->sum('amount'),
                'month' => (float) FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$day->startOfMonth()->toDateString(), $day->toDateString()])->sum('amount'),
                'outstanding' => round((float) (clone $open)->sum(DB::raw('total - paid')), 2),
                'overdueStudents' => (clone $open)->whereDate('due_date', '<', $day->toDateString())->distinct()->count('student_id'),
                'expensesMonth' => $user->is_owner || $can('expenses.view', 'accounts.reports') ? (float) Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$day->startOfMonth()->toDateString(), $day->toDateString()])->sum('amount') : null,
                'pendingExpenses' => $user->is_owner || $can('expenses.approve') ? Expense::query()->where('status', 'pending')->count() : 0,
            ];
        }

        $extra = $this->roleWidgets($request, $session);

        return Inertia::render('tenant/dashboard', $extra + [
            'feesSummary' => $feesSummary,
            'attendanceToday' => $attendanceToday,
            'stats' => $stats,
            'session' => $session?->only(['id', 'name']),
            'activeBranch' => $branch->get()?->only(['id', 'name', 'code']),
            'branchCount' => Branch::query()->count(),
            'setup' => $setup,
            'mySchedule' => $mySchedule,
            'today' => now(config('taleem.timezone'))->format('l'),
            'workingToday' => in_array($today, $settings->get($institution, 'academic.working_days', []), true),
            'classChart' => $classChart,
            'chartKind' => $chartKind,
            'canViewActivity' => $can('audit.view'),
            'activity' => $activity->map(fn (AuditLog $log) => [
                'id' => $log->id, 'action' => $log->action, 'description' => $log->description,
                'subject' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'user' => $names[$log->user_id] ?? null, 'created_at' => $log->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Widgets that depend on what the person does (teacher, accountant, principal,
     * receptionist) — chosen from permissions and teaching assignments, not role names.
     */
    private function roleWidgets(Request $request, ?AcademicSession $session): array
    {
        $u = $request->user();
        $inst = app(TenantContext::class)->require();
        $can = fn (string ...$p) => $u->is_owner || $u->hasAnyPermission($p);
        $today = LocalDate::today();
        $out = [
            'roleLabel' => $u->is_owner ? 'Owner' : ($u->roles()->where('roles.institution_id', $inst->id)->orderBy('roles.id')->value('roles.name') ?? null),
            'quickSearch' => $can('students.view'),
            'myWork' => null, 'recentPayments' => null, 'exams' => null, 'notices' => null, 'events' => null,
        ];

        // Teacher: marks still to enter for my subjects, and my homework to check.
        $employee = $u->employee;
        if ($employee && $session) {
            $marks = [];
            if ($inst->hasModule('exams') && $u->hasPermission('marks.enter') && ! $u->hasPermission('marks.enter_all')) {
                $service = app(ExamService::class);
                foreach (Exam::query()->where('session_id', $session->id)->whereNull('published_at')->latest('id')->limit(5)->get() as $exam) {
                    $ids = $service->enterablePaperIds($u, $exam) ?? collect();
                    foreach (ExamPaper::query()->whereIn('id', $ids)->with(['subject:id,name', 'schoolClass:id,name'])->withCount(['marks as entered' => fn ($q) => $q->where(fn ($x) => $x->whereNotNull('marks')->orWhere('is_absent', true))])->get() as $p) {
                        $students = $service->roster($exam, $p->class_id)->count();
                        if ($students > $p->entered) {
                            $marks[] = ['exam_id' => $exam->id, 'paper_id' => $p->id, 'exam' => $exam->name, 'label' => ($p->schoolClass?->name ?? '').' · '.($p->subject?->name ?? ''), 'entered' => $p->entered, 'students' => $students];
                        }
                    }
                }
            }
            $homework = [];
            if ($inst->hasModule('homework') && $can('homework.create')) {
                $homework = Homework::query()->where('created_by', $u->id)->whereBetween('due_on', [$today->subDays(3)->toDateString(), $today->addDays(3)->toDateString()])
                    ->with(['schoolClass:id,name', 'section:id,name'])->withCount(['checks as checked'])->orderBy('due_on')->limit(6)->get()
                    ->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'class' => trim(($h->schoolClass?->name ?? '').($h->section ? ' – '.$h->section->name : '')), 'due_on' => $h->due_on->toDateString(), 'checked' => $h->checked])->all();
            }
            if ($marks || $homework || $u->hasPermission('marks.enter') || $can('homework.create')) {
                $out['myWork'] = ['marks' => array_slice($marks, 0, 8), 'marksMore' => max(0, count($marks) - 8), 'homework' => $homework, 'canHomework' => $inst->hasModule('homework') && $can('homework.create')];
            }
        }

        // Accountant / front desk: today's receipts.
        if ($inst->hasModule('fees') && $can('fees.collect', 'fees.view')) {
            $out['recentPayments'] = FeePayment::query()->where('status', 'valid')->whereDate('paid_on', $today->toDateString())->with('student:id,name,admission_no')->latest('id')->limit(30)->get()
                ->groupBy('receipt_group')->take(6)->map(fn ($g) => ['group' => $g->first()->receipt_group, 'receipt_no' => $g->first()->receipt_no, 'student' => $g->pluck('student.name')->unique()->implode(', '), 'amount' => round($g->sum('amount'), 2), 'method' => FeePayment::METHODS[$g->first()->method] ?? $g->first()->method])->values()->all();
        }

        // Principal / exam controller: exam progress this session.
        if ($inst->hasModule('exams') && $session && $can('results.calculate', 'results.publish')) {
            $out['exams'] = Exam::query()->where('session_id', $session->id)->withCount(['papers', 'results'])->latest('id')->limit(4)->get()->map(function ($e) {
                $paperIds = $e->papers()->pluck('id');
                $entered = ExamMark::query()->whereIn('paper_id', $paperIds)->where(fn ($q) => $q->whereNotNull('marks')->orWhere('is_absent', true))->count();

                return ['id' => $e->id, 'name' => $e->name, 'papers' => $e->papers_count, 'entered' => $entered, 'results' => $e->results_count, 'published' => $e->published_at !== null, 'start_date' => $e->start_date?->toDateString()];
            })->all();
        }

        if ($inst->hasModule('communication') && $can('notices.view', 'notices.create')) {
            $out['notices'] = Notice::query()->forBranch(app(BranchContext::class)->id())->live()->orderByDesc('is_pinned')->orderByDesc('publish_on')->limit(4)->get()
                ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'publish_on' => $n->publish_on->toDateString(), 'is_pinned' => $n->is_pinned, 'audience' => $n->audience])->all();
        }
        if ($inst->hasModule('events') && $can('events.view', 'events.create')) {
            $out['events'] = Event::query()->forBranch(app(BranchContext::class)->id())->where('ends_on', '>=', $today->toDateString())->where('starts_on', '<=', $today->addDays(30)->toDateString())->orderBy('starts_on')->limit(5)->get()
                ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'type' => $e->type, 'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString()])->all();
        }

        return $out;
    }
}
