<?php

namespace App\Modules\Dashboard;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Accounts\Expense;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Support\LocalDate;
use Illuminate\Support\Facades\DB;

/** Today's numbers for the website dashboard and the owner's app (one source, same figures). */
class DashboardMetrics
{
    public function __construct(private TenantContext $tenant) {}

    /** @return array<string, mixed>|null */
    public function attendanceToday(User $user, ?AcademicSession $session): ?array
    {
        $institution = $this->tenant->require();
        $can = fn (string ...$p) => $user->hasAnyPermission($p);
        $classIds = SchoolClass::query()->pluck('id');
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

        return $attendanceToday;
    }

    /** @return array<string, mixed>|null */
    public function feesSummary(User $user): ?array
    {
        $institution = $this->tenant->require();
        $can = fn (string ...$p) => $user->hasAnyPermission($p);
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

        return $feesSummary;
    }
}
