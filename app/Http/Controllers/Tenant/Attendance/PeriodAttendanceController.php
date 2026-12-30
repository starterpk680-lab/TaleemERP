<?php

namespace App\Http\Controllers\Tenant\Attendance;

use App\Core\Settings\InstitutionSettings;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\PeriodAttendance;
use App\Models\Attendance\PeriodAttendanceSheet;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Attendance\PeriodAttendanceService;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Period attendance: teachers mark their own periods; registers and "missed classes" for the office. */
class PeriodAttendanceController extends Controller
{
    public function __construct(private PeriodAttendanceService $periods, private AttendanceService $daily) {}

    public function index(Request $request): Response
    {
        $u = $request->user();
        $date = AttendanceController::date($request->query('date'));
        $tab = in_array($request->query('tab'), ['mark', 'register', 'missed'], true) ? $request->query('tab') : 'mark';
        $reports = $u->is_owner || $u->hasPermission('attendance.reports');
        $sections = Section::query()->whereIn('class_id', SchoolClass::query()->where('status', 'active')->select('id'))->with('schoolClass:id,name,numeric_level,sort_order')->get()
            ->sortBy(fn ($s) => [$s->schoolClass?->numeric_level, $s->schoolClass?->sort_order, $s->name])->values();
        $sectionId = $request->integer('section') ?: null;
        $props = [
            'mode' => $this->periods->mode(), 'tab' => $tab, 'date' => $date->toDateString(), 'today' => LocalDate::today()->toDateString(),
            'workingDay' => $this->daily->isWorkingDay($date),
            'sections' => $sections->map(fn ($s) => ['id' => $s->id, 'label' => $s->label()]),
            'sectionId' => $sectionId, 'canReports' => $reports, 'marksAll' => $this->daily->marksAll($u),
            'slots' => [], 'register' => null, 'missed' => [], 'from' => null, 'to' => null,
        ];
        if ($tab === 'mark') {
            $props['slots'] = $this->periods->slots($u, $date, $sectionId)->values();
        } elseif ($tab === 'register' && $reports && $sectionId) {
            $props['register'] = $this->register(Section::query()->findOrFail($sectionId), $date);
        } elseif ($tab === 'missed' && $reports) {
            $from = AttendanceController::date($request->query('from') ?: $date->subDays(6)->toDateString())->toDateString();
            $to = AttendanceController::date($request->query('to') ?: $date->toDateString())->toDateString();
            $props['missed'] = $this->periods->missed(min($from, $to), max($from, $to), $sectionId)->values();
            $props['from'] = $from;
            $props['to'] = $to;
        }

        return Inertia::render('tenant/attendance/periods', $props);
    }

    public function take(Request $request, Section $section, int $period): Response|JsonResponse
    {
        $date = AttendanceController::date($request->query('date'));
        abort_unless($this->daily->inBranch($section), 404);
        $entry = $this->periods->entry($section, $date, $period);
        abort_unless($entry, 404, 'This period is not on the timetable for this section on that day.');
        abort_unless($this->periods->canMark($request->user(), $entry) || $request->user()->hasPermission('attendance.reports'), 403);
        $session = AcademicSession::current();
        $roster = $this->daily->roster($section, $session, $date);
        $sheet = PeriodAttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->where('period_id', $period)->with('taker:id,name')->first();
        $marks = $sheet ? $sheet->records()->pluck('status', 'student_id') : collect();
        $suggest = $this->periods->suggestions($section, $date);
        $entry->load(['subject:id,name', 'period' => fn ($q) => $q->withoutGlobalScope('branch')]);
        $section->load('schoolClass:id,name');

        return $this->respondPage($request, 'tenant/attendance/period-take', [
            'date' => $date->toDateString(), 'today' => LocalDate::today()->toDateString(),
            'section' => ['id' => $section->id, 'label' => $section->label()],
            'period' => ['id' => $period, 'name' => $entry->period?->name, 'time' => substr((string) $entry->period?->starts_at, 0, 5).'–'.substr((string) $entry->period?->ends_at, 0, 5), 'subject' => $entry->subject?->name],
            'students' => $roster->map(fn (StudentEnrollment $e) => ['id' => $e->student_id, 'name' => $e->student->name, 'roll_no' => $e->roll_no, 'status' => $marks[$e->student_id] ?? null, 'daily' => $suggest[$e->student_id] ?? null])->values(),
            'sheet' => $sheet ? ['by' => $sheet->taker?->name, 'at' => $sheet->updated_at?->toIso8601String()] : null,
            'canMark' => $this->periods->canMark($request->user(), $entry) && ($date->isSameDay(LocalDate::today()) || $request->user()->is_owner || $request->user()->hasPermission('attendance.edit_locked')),
            'allowLate' => (bool) app(InstitutionSettings::class)->get($request->user()->institution, 'attendance.allow_late', true),
            'mode' => $this->periods->mode(),
        ]);
    }

    public function store(Request $request, Section $section, int $period): RedirectResponse|JsonResponse
    {
        abort_unless($this->periods->enabled(), 422, 'Period attendance is switched off (Settings → Attendance).');
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'marks' => ['required', 'array'], 'marks.*' => ['required', Rule::in(['present', 'absent', 'late', 'leave'])]]);
        $date = AttendanceController::date($data['date']);
        abort_unless($this->daily->inBranch($section), 404);
        $entry = $this->periods->entry($section, $date, $period);
        abort_unless($entry, 404);
        abort_unless($this->periods->canMark($request->user(), $entry), 403, 'Only the teacher of this period can mark it.');
        $sheet = $this->periods->save($section, $date, $entry, $data['marks'], $request->user());

        return $this->respondDone($request, "Attendance saved for {$section->label()} · ".(Period::query()->withoutGlobalScope('branch')->find($period)?->name ?? 'period')." — {$sheet->absent} absent.",
            ['absent' => $sheet->absent], redirect()->route('tenant.attendance.periods.index', ['date' => $date->toDateString()]));
    }

    /** Students × periods for one section and day, with the daily register next to it. */
    private function register(Section $section, $date): array
    {
        abort_unless($this->daily->inBranch($section), 404);
        $session = AcademicSession::current();
        $sheets = PeriodAttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->with(['period', 'subject:id,name', 'teacher:id,name'])->get()->sortBy(fn ($s) => $s->period?->sort_order)->values();
        $records = PeriodAttendance::query()->whereIn('sheet_id', $sheets->pluck('id'))->get()->groupBy('student_id');
        $daily = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->first()?->records()->pluck('status', 'student_id') ?? collect();
        $roster = $session ? $this->daily->roster($section, $session, $date) : collect();

        return [
            'section' => $section->label(),
            'periods' => $sheets->map(fn ($s) => ['sheet_id' => $s->id, 'name' => $s->period?->name, 'subject' => $s->subject?->name, 'teacher' => $s->teacher?->name])->values(),
            'students' => $roster->map(fn ($e) => [
                'id' => $e->student_id, 'name' => $e->student->name, 'roll_no' => $e->roll_no, 'daily' => $daily[$e->student_id] ?? null,
                'periods' => $sheets->mapWithKeys(fn ($s) => [$s->id => ($records[$e->student_id] ?? collect())->firstWhere('sheet_id', $s->id)?->status])->all(),
            ])->values(),
        ];
    }
}
