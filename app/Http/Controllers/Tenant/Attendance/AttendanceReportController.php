<?php

namespace App\Http\Controllers\Tenant\Attendance;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Employee;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Attendance reports: daily summary + absentees, monthly register (screen,
 * A4 landscape print, Excel), student-wise %, section-wise % and staff
 * monthly summary. Present + late count as attended; leave counts as not attended.
 */
class AttendanceReportController extends Controller
{
    public const TABS = ['daily', 'register', 'students', 'sections', 'staff'];

    public function __construct(private TenantContext $tenant, private AttendanceService $attendance) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'daily';
        $user = $request->user();
        if ($tab === 'staff') {
            abort_unless($user->is_owner || $user->hasPermission('staff_attendance.view'), 403);
        } else {
            abort_unless($user->is_owner || $user->hasPermission('attendance.reports'), 403);
        }
        $f = $this->filters($request);
        $data = match ($tab) {
            'daily' => $this->daily($f['date']),
            'register' => $f['section'] ? $this->register($f['section'], $f['month']) : null,
            'students' => $this->studentWise($f),
            'sections' => $this->sectionWise($f['from'], $f['to']),
            'staff' => $this->staffMonthly($f['month']),
        };

        if (in_array($request->query('export'), ['xlsx', 'csv'], true) && $data) {
            return $this->export($tab, $data, $request->query('export'), $f);
        }

        return Inertia::render('tenant/attendance/reports', [
            'tab' => $tab,
            'filters' => ['date' => $f['date']->toDateString(), 'month' => $f['month']->format('Y-m'), 'from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString(), 'section' => $f['section']?->id, 'class' => $f['class'], 'below' => $f['below']],
            'classes' => SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sections' => $c->sections->map->only(['id', 'name'])->values()]),
            'data' => $data,
            'can' => ['students' => $user->is_owner || $user->hasPermission('attendance.reports'), 'staff' => $user->is_owner || $user->hasPermission('staff_attendance.view')],
        ]);
    }

    /** Printable monthly register (A4 landscape) for a section or for staff. */
    public function print(Request $request): View
    {
        $f = $this->filters($request);
        $institution = $this->tenant->require();
        if ($request->query('tab') === 'staff') {
            abort_unless($request->user()->is_owner || $request->user()->hasPermission('staff_attendance.view'), 403);

            return view('print.attendance-register', ['institution' => $institution, 'title' => 'Staff attendance', 'subtitle' => $f['month']->format('F Y'), 'data' => $this->staffMonthly($f['month']), 'short' => StaffAttendance::SHORT]);
        }
        abort_unless($request->user()->is_owner || $request->user()->hasPermission('attendance.reports'), 403);
        abort_unless($f['section'], 404);
        $data = $this->register($f['section'], $f['month']);

        return view('print.attendance-register', ['institution' => $institution, 'title' => "Attendance register · {$data['label']}", 'subtitle' => $f['month']->format('F Y').($data['session'] ? " · Session {$data['session']}" : ''), 'data' => $data, 'short' => StudentAttendance::SHORT]);
    }

    // ------------------------------------------------------------------ data

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $month = null;
        try {
            $month = $request->query('month') ? CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')) : null;
        } catch (Throwable) {
        }
        $month ??= LocalDate::today()->startOfMonth();
        $session = AcademicSession::current();
        $from = AttendanceController::date($request->query('from', $session ? CarbonImmutable::parse($session->starts_on)->toDateString() : LocalDate::today()->startOfMonth()->toDateString()));
        $to = AttendanceController::date($request->query('to'));
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $section = $request->integer('section') ? Section::query()->find($request->integer('section')) : null;
        if ($section && ! $this->attendance->inBranch($section)) {
            $section = null;
        }

        return [
            'date' => AttendanceController::date($request->query('date')), 'month' => $month, 'from' => $from, 'to' => $to,
            'section' => $section, 'class' => $request->integer('class') ?: null, 'below' => $request->integer('below') ?: null,
        ];
    }

    private function daily(CarbonImmutable $date): array
    {
        $session = AcademicSession::current();
        $sheets = AttendanceSheet::query()->whereDate('date', $date->toDateString())->with('taker:id,name')->get()->keyBy('section_id');
        $classes = SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get();
        $sections = [];
        foreach ($classes as $c) {
            foreach ($c->sections as $s) {
                $sheet = $sheets[$s->id] ?? null;
                $sections[] = ['label' => "{$c->name} {$s->name}", 'taken' => (bool) $sheet, 'present' => $sheet?->present ?? 0, 'absent' => $sheet?->absent ?? 0, 'late' => $sheet?->late ?? 0, 'leave' => $sheet?->leave ?? 0, 'percent' => $sheet?->percent(), 'by' => $sheet?->taker?->name];
            }
        }
        $absent = StudentAttendance::query()->whereIn('sheet_id', $sheets->pluck('id'))->whereIn('status', ['absent', 'leave'])
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')->with('guardians'), 'sheet.section:id,name', 'sheet.schoolClass:id,name'])->get();
        $streaks = [];
        foreach ($absent->where('status', 'absent')->groupBy('sheet_id') as $rows) {
            $sheet = $rows->first()->sheet;
            $ctx = $this->attendance->context($sheet->section, $rows->pluck('student_id')->all(), $date);
            foreach ($ctx['students'] as $id => $c) {
                $streaks[$id] = $c['streak'] + 1;
            }
        }

        return [
            'date' => $date->toDateString(),
            'workingDay' => $this->attendance->isWorkingDay($date),
            'sections' => $sections,
            'absentees' => $absent->map(fn ($r) => [
                'student_id' => $r->student_id, 'name' => $r->student?->name, 'admission_no' => $r->student?->admission_no, 'class' => trim(($r->sheet->schoolClass?->name ?? '').' '.($r->sheet->section?->name ?? '')),
                'status' => $r->status, 'remark' => $r->remark, 'phone' => PhoneNumber::display($r->student?->primaryGuardian()?->phone), 'days' => $streaks[$r->student_id] ?? null,
            ])->sortBy([['status', 'asc'], ['class', 'asc'], ['name', 'asc']])->values()->all(),
            'session' => $session?->name,
        ];
    }

    /** Students × days grid for one section and month. */
    private function register(Section $section, CarbonImmutable $month): array
    {
        $section->load('schoolClass:id,name');
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $sheets = AttendanceSheet::query()->where('section_id', $section->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
        $records = StudentAttendance::query()->whereIn('sheet_id', $sheets->pluck('id'))->get(['student_id', 'date', 'status']);
        $sessionIds = $sheets->pluck('session_id')->unique();
        $session = AcademicSession::query()->whereIn('id', $sessionIds->isEmpty() ? [AcademicSession::current()?->id] : $sessionIds)->first();

        // Everyone enrolled in the section that month, plus anyone with a record.
        $ids = StudentEnrollment::query()->where('section_id', $section->id)->when($session, fn ($q) => $q->where('session_id', $session->id))
            ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $start->toDateString()))->pluck('roll_no', 'student_id');
        $students = Student::query()->withoutGlobalScope('branch')->withTrashed()->whereIn('id', $ids->keys()->merge($records->pluck('student_id'))->unique())->get(['id', 'name', 'admission_no', 'status']);
        $byStudent = $records->groupBy('student_id');

        $days = collect(CarbonPeriod::create($start, $end))->map(fn ($d) => ['date' => $d->toDateString(), 'day' => (int) $d->format('j'), 'dow' => $d->format('D'), 'taken' => $sheets->contains(fn ($s) => $s->date->isSameDay($d)), 'working' => $this->attendance->isWorkingDay(CarbonImmutable::parse($d))])->all();

        $rows = $students->map(function ($s) use ($byStudent, $ids) {
            $marks = ($byStudent[$s->id] ?? collect())->mapWithKeys(fn ($r) => [$r->date->toDateString() => $r->status]);

            return ['id' => $s->id, 'name' => $s->name, 'admission_no' => $s->admission_no, 'roll_no' => $ids[$s->id] ?? null, 'left' => ! in_array($s->status, ['active', 'inactive'], true), 'marks' => $marks->all(), ...AttendanceService::totals($marks->countBy()->all())];
        })->sortBy(fn ($r) => [$r['roll_no'] ?? PHP_INT_MAX, $r['name']])->values()->all();

        return ['label' => "{$section->schoolClass?->name} {$section->name}", 'month' => $month->format('Y-m'), 'session' => $session?->name, 'days' => $days, 'rows' => $rows, 'daysTaken' => $sheets->count()];
    }

    private function studentWise(array $f): array
    {
        $session = AcademicSession::current();
        $q = StudentEnrollment::query()->where('status', 'active')->when($session, fn ($w) => $w->where('session_id', $session->id))
            ->whereHas('student', fn ($w) => $w->withoutGlobalScope('branch')->whereIn('status', ['active', 'inactive']));
        if ($f['section']) {
            $q->where('section_id', $f['section']->id);
        } elseif ($f['class']) {
            $q->where('class_id', $f['class']);
        }
        $enrollments = $q->with(['student' => fn ($w) => $w->withoutGlobalScope('branch'), 'schoolClass:id,name', 'section:id,name'])->limit(3000)->get();
        $counts = StudentAttendance::query()->whereIn('student_id', $enrollments->pluck('student_id'))->whereBetween('date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->selectRaw('student_id, status, count(*) c')->groupBy('student_id', 'status')->get()->groupBy('student_id');

        $rows = $enrollments->map(fn ($e) => [
            'id' => $e->student_id, 'name' => $e->student->name, 'admission_no' => $e->student->admission_no, 'class' => $e->label(), 'roll_no' => $e->roll_no,
            ...AttendanceService::totals(($counts[$e->student_id] ?? collect())->pluck('c', 'status')->all()),
        ]);
        if ($f['below']) {
            $rows = $rows->filter(fn ($r) => $r['percent'] !== null && $r['percent'] < $f['below']);
        }

        return ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString(), 'rows' => $rows->sortBy([['percent', 'asc'], ['class', 'asc'], ['roll_no', 'asc']])->values()->all()];
    }

    private function sectionWise(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sheets = AttendanceSheet::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('section_id, count(*) days, sum(present) p, sum(absent) a, sum(late) l, sum(`leave`) lv')->groupBy('section_id')->get()->keyBy('section_id');
        $working = collect(CarbonPeriod::create($from, min($to, LocalDate::today())))->filter(fn ($d) => $this->attendance->isWorkingDay(CarbonImmutable::parse($d)))->count();
        $rows = [];
        foreach (SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name')->get() as $c) {
            foreach ($c->sections as $s) {
                $x = $sheets[$s->id] ?? null;
                $rows[] = ['label' => "{$c->name} {$s->name}", 'days' => (int) ($x->days ?? 0), 'working' => $working, ...AttendanceService::totals(['present' => $x->p ?? 0, 'absent' => $x->a ?? 0, 'late' => $x->l ?? 0, 'leave' => $x->lv ?? 0])];
            }
        }

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'working' => $working, 'rows' => $rows];
    }

    private function staffMonthly(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $records = StaffAttendance::query()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get(['employee_id', 'date', 'status'])->groupBy('employee_id');
        $staff = Employee::query()->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $records->keys()))->orderByDesc('is_teacher')->orderBy('name')->get(['id', 'name', 'employee_no', 'designation']);
        $taken = StaffAttendance::query()->whereBetween('date', [$start->toDateString(), $end->toDateString()])->distinct()->pluck('date')->map(fn ($d) => CarbonImmutable::parse($d)->toDateString());

        $days = collect(CarbonPeriod::create($start, $end))->map(fn ($d) => ['date' => $d->toDateString(), 'day' => (int) $d->format('j'), 'dow' => $d->format('D'), 'taken' => $taken->contains($d->toDateString()), 'working' => $this->attendance->isWorkingDay(CarbonImmutable::parse($d))])->all();
        $rows = $staff->map(function ($e) use ($records) {
            $marks = ($records[$e->id] ?? collect())->mapWithKeys(fn ($r) => [$r->date->toDateString() => $r->status]);
            $c = $marks->countBy();
            $total = $marks->count();

            return ['id' => $e->id, 'name' => $e->name, 'admission_no' => $e->employee_no, 'designation' => $e->designation, 'marks' => $marks->all(),
                'present' => (int) ($c['present'] ?? 0), 'absent' => (int) ($c['absent'] ?? 0), 'late' => (int) ($c['late'] ?? 0), 'half_day' => (int) ($c['half_day'] ?? 0), 'leave' => (int) ($c['leave'] ?? 0), 'total' => $total,
                'percent' => $total ? round((($c['present'] ?? 0) + ($c['late'] ?? 0) + 0.5 * ($c['half_day'] ?? 0)) * 100 / $total, 1) : null];
        })->values()->all();

        return ['label' => 'Staff', 'month' => $month->format('Y-m'), 'days' => $days, 'rows' => $rows, 'daysTaken' => $taken->count()];
    }

    // ---------------------------------------------------------------- export

    private function export(string $tab, array $data, string $format, array $f): StreamedResponse
    {
        [$header, $rows] = match ($tab) {
            'daily' => [['Class', 'Taken', 'Present', 'Absent', 'Late', 'Leave', 'Attendance %', 'Taken by'], collect($data['sections'])->map(fn ($r) => [$r['label'], $r['taken'] ? 'Yes' : 'No', $r['present'], $r['absent'], $r['late'], $r['leave'], $r['percent'] ?? '', $r['by'] ?? ''])],
            'students' => [['Admission no.', 'Name', 'Class', 'Roll no.', 'Present', 'Absent', 'Late', 'Leave', 'Days marked', 'Attendance %'], collect($data['rows'])->map(fn ($r) => [$r['admission_no'], $r['name'], $r['class'], $r['roll_no'] ?? '', $r['present'], $r['absent'], $r['late'], $r['leave'], $r['total'], $r['percent'] ?? ''])],
            'sections' => [['Class', 'Days taken', 'Working days', 'Present', 'Absent', 'Late', 'Leave', 'Attendance %'], collect($data['rows'])->map(fn ($r) => [$r['label'], $r['days'], $r['working'], $r['present'], $r['absent'], $r['late'], $r['leave'], $r['percent'] ?? ''])],
            'register', 'staff' => $this->registerRows($data, $tab === 'staff' ? StaffAttendance::SHORT : StudentAttendance::SHORT, $tab === 'staff'),
        };
        $name = 'attendance-'.$tab.'-'.match ($tab) {
            'daily' => $f['date']->toDateString(),
            'register', 'staff' => $f['month']->format('Y-m').($tab === 'register' ? '-'.str($data['label'])->slug() : ''),
            default => $f['from']->toDateString().'-to-'.$f['to']->toDateString(),
        }.'.'.$format;

        return response()->streamDownload(function () use ($header, $rows, $format) {
            $w = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues($header));
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $r)));
            }
            $w->close();
        }, $name);
    }

    /** @return array{0: list<string>, 1: Collection<int, list<mixed>>} */
    private function registerRows(array $data, array $short, bool $staff): array
    {
        $header = [$staff ? 'Staff no.' : 'Roll no.', 'Name', ...array_map(fn ($d) => (string) $d['day'], $data['days']), 'P', 'A', 'L', $staff ? 'H' : 'Lv', ...($staff ? ['Lv'] : []), '%'];
        $rows = collect($data['rows'])->map(fn ($r) => [
            $staff ? $r['admission_no'] : ($r['roll_no'] ?? ''), $r['name'],
            ...array_map(fn ($d) => isset($r['marks'][$d['date']]) ? $short[$r['marks'][$d['date']]] : '', $data['days']),
            $r['present'], $r['absent'], $r['late'], $staff ? $r['half_day'] : $r['leave'], ...($staff ? [$r['leave']] : []), $r['percent'] ?? '',
        ]);

        return [$header, $rows];
    }
}
