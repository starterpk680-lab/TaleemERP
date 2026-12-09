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
use App\Models\Attendance\StaffAttendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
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
                ->map(fn ($e) => ['time' => substr((string) $e->period?->starts_at, 0, 5).'–'.substr((string) $e->period?->ends_at, 0, 5), 'subject' => $e->subject?->name, 'section' => $e->section?->label(), 'room' => $e->room])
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

        return Inertia::render('tenant/dashboard', [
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
}
