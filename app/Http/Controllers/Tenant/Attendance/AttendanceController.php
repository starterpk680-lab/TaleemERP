<?php

namespace App\Http\Controllers\Tenant\Attendance;

use App\Core\Records\RecordLock;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceEdit;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StudentAttendance;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Attendance\PeriodAttendanceService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Student attendance: today's overview of sections and the marking sheet. */
class AttendanceController extends Controller
{
    public function __construct(private TenantContext $tenant, private AttendanceService $attendance) {}

    public static function date(?string $value): CarbonImmutable
    {
        try {
            $d = $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
        } catch (Throwable) {
            $d = null;
        }

        return $d && $d->year > 2000 ? $d : LocalDate::today();
    }

    public function index(Request $request): Response
    {
        $date = self::date($request->query('date'));
        $session = AcademicSession::current();
        $user = $request->user();
        $markable = $this->attendance->markableSectionIds($user, $session);
        $seeAll = $markable === null || $user->hasPermission('attendance.reports');

        $classes = SchoolClass::query()->ordered()->where('status', 'active')->with('sections:id,class_id,name,class_teacher_id', 'sections.classTeacher:id,name')->get();
        $sheets = AttendanceSheet::query()->whereDate('date', $date->toDateString())->with('taker:id,name')->get()->keyBy('section_id');
        $strength = $session ? StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')->where('status', 'active'))
            ->selectRaw('section_id, count(*) c')->groupBy('section_id')->pluck('c', 'section_id') : collect();

        $rows = [];
        foreach ($classes as $class) {
            foreach ($class->sections as $section) {
                $mine = $markable === null || $markable->contains($section->id);
                if (! $seeAll && ! $mine) {
                    continue;
                }
                $sheet = $sheets[$section->id] ?? null;
                $rows[] = [
                    'section_id' => $section->id, 'class' => $class->name, 'section' => $section->name, 'teacher' => $section->classTeacher?->name,
                    'strength' => (int) ($strength[$section->id] ?? 0), 'can_mark' => $mine && $user->hasAnyPermission(['attendance.mark', 'attendance.mark_all']) || $user->is_owner,
                    'sheet' => $sheet ? ['present' => $sheet->present, 'absent' => $sheet->absent, 'late' => $sheet->late, 'leave' => $sheet->leave, 'percent' => $sheet->percent(), 'locked' => $sheet->isLocked(), 'by' => $sheet->taker?->name, 'at' => $sheet->created_at?->toIso8601String()] : null,
                ];
            }
        }
        $taken = collect($rows)->whereNotNull('sheet');
        $sum = fn (string $k) => $taken->sum(fn ($r) => $r['sheet'][$k]);
        $total = $sum('present') + $sum('absent') + $sum('late') + $sum('leave');

        return Inertia::render('tenant/attendance/index', [
            'date' => $date->toDateString(),
            'today' => LocalDate::today()->toDateString(),
            'workingDay' => $this->attendance->isWorkingDay($date),
            'session' => $session?->only(['id', 'name', 'starts_on', 'ends_on']),
            'rows' => $rows,
            'summary' => ['sections' => count($rows), 'taken' => $taken->count(), 'present' => $sum('present'), 'absent' => $sum('absent'), 'late' => $sum('late'), 'leave' => $sum('leave'), 'percent' => $total ? round(($sum('present') + $sum('late')) * 100 / $total, 1) : null],
            'mineOnly' => ! $seeAll,
        ]);
    }

    public function take(Request $request, Section $section, InstitutionSettings $settings): Response|RedirectResponse
    {
        $date = self::date($request->query('date'));
        $session = AcademicSession::current();
        $user = $request->user();
        $slug = $this->tenant->require()->slug;
        if (! $session) {
            return redirect()->route('tenant.attendance.index', ['institution' => $slug])->withErrors(['action' => 'Create the current academic session first.']);
        }
        abort_unless($this->attendance->inBranch($section), 404);
        $canMark = $this->attendance->canMark($user, $section, $session);
        abort_unless($canMark || $user->hasPermission('attendance.reports'), 403);

        $section->load('schoolClass:id,name');
        $roster = $this->attendance->roster($section, $session, $date);
        $sheet = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->with('taker:id,name')->first();
        $marks = $sheet ? $sheet->records()->get()->keyBy('student_id') : collect();
        $context = $this->attendance->context($section, $roster->pluck('student_id')->all(), $date);
        $locked = $sheet?->isLocked() ?? false;
        $canEditLocked = app(RecordLock::class)->canOverride($user, 'student_attendance');
        $s = $settings->all($this->tenant->require())['attendance'];

        return Inertia::render('tenant/attendance/take', [
            'date' => $date->toDateString(),
            'today' => LocalDate::today()->toDateString(),
            'workingDay' => $this->attendance->isWorkingDay($date),
            'inSession' => $date->betweenIncluded(CarbonImmutable::parse($session->starts_on), CarbonImmutable::parse($session->ends_on)),
            'section' => ['id' => $section->id, 'name' => $section->name, 'class' => $section->schoolClass?->name],
            'students' => $roster->map(fn (StudentEnrollment $e) => [
                'id' => $e->student_id, 'name' => $e->student->name, 'roll_no' => $e->roll_no, 'admission_no' => $e->student->admission_no,
                'father_name' => $e->student->father_name, 'photo' => $e->student->photoUrl(),
                'status' => $marks[$e->student_id]->status ?? null, 'remark' => $marks[$e->student_id]->remark ?? null,
                ...$context['students'][$e->student_id],
            ])->values(),
            'recentDays' => $context['days'],
            'sheet' => $sheet ? ['locked' => $locked, 'by' => $sheet->taker?->name, 'at' => $sheet->created_at?->toIso8601String(), 'updated_at' => $sheet->updated_at?->toIso8601String()] : null,
            'edits' => $sheet ? AttendanceEdit::query()->where('sheet_id', $sheet->id)->with(['student:id,name', 'user:id,name'])->latest('id')->limit(50)->get()->map(fn ($e) => ['id' => $e->id, 'student' => $e->student?->name, 'from' => $e->from_status, 'to' => $e->to_status, 'reason' => $e->reason, 'by' => $e->user?->name, 'at' => $e->created_at?->toIso8601String()]) : [],
            'can' => ['mark' => $canMark && (! $locked || $canEditLocked), 'editLocked' => $canEditLocked],
            'allowLate' => (bool) $s['allow_late'],
            'lockAfterSubmit' => app(RecordLock::class)->mode('student_attendance') !== 'open',
            'lockRule' => app(RecordLock::class)->info('student_attendance', $user),
            'otherSections' => $this->otherSections($user, $session, $section->id),
            'mode' => $s['mode'] ?? 'daily',
        ]);
    }

    public function store(Request $request, Section $section): RedirectResponse|JsonResponse
    {
        $session = AcademicSession::current() ?? abort(422, 'No current session.');
        abort_unless($this->attendance->inBranch($section), 404);
        abort_unless($this->attendance->canMark($request->user(), $section, $session), 403);
        if (app(PeriodAttendanceService::class)->mode() === 'period') {
            throw ValidationException::withMessages(['marks' => 'This school takes attendance in each period. The day’s register is filled in from the periods automatically.']);
        }
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'marks' => ['required', 'array', 'max:500'],
            'marks.*.status' => ['required', 'string', 'in:'.implode(',', array_keys(StudentAttendance::STATUSES))],
            'marks.*.remark' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        $sheet = $this->attendance->save($section, $session, $date, $data['marks'], $request->user(), $data['reason'] ?? null);

        return $this->respondDone($request, "Attendance saved: {$sheet->present} present, {$sheet->absent} absent".($sheet->late ? ", {$sheet->late} late" : '').($sheet->leave ? ", {$sheet->leave} on leave" : '').'.',
            ['sheet' => ['present' => $sheet->present, 'absent' => $sheet->absent, 'late' => $sheet->late, 'leave' => $sheet->leave, 'locked' => $sheet->isLocked()]],
            redirect()->route('tenant.attendance.index', ['institution' => $this->tenant->require()->slug, 'date' => $date->toDateString()]));
    }

    /** @return list<array{id: int, label: string}> */
    public function otherSections($user, AcademicSession $session, int $current): array
    {
        $ids = $this->attendance->markableSectionIds($user, $session);

        return Section::query()->when($ids !== null, fn ($q) => $q->whereIn('sections.id', $ids))
            ->join('classes', 'classes.id', '=', 'sections.class_id')->where('classes.status', 'active')->whereNull('classes.deleted_at')
            ->orderBy('classes.numeric_level')->orderBy('classes.sort_order')->orderBy('sections.name')
            ->get(['sections.id', 'sections.name', 'classes.name as class_name'])
            ->map(fn ($s) => ['id' => $s->id, 'label' => "{$s->class_name} {$s->name}"])->all();
    }
}
