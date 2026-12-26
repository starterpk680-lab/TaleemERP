<?php

namespace App\Modules\Attendance;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Events\StudentsMarkedAbsent;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\TimetableEntry;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\PeriodAttendance;
use App\Models\Attendance\PeriodAttendanceSheet;
use App\Models\Attendance\StudentAttendance;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Period-wise attendance: the subject teacher marks the students present in their
 * period (from the timetable).
 *  - mode "period": the day's register is worked out from the periods (present if in
 *    any period), so reports, the portal and absence SMS keep working.
 *  - mode "both": the class teacher keeps the daily register and the periods show who
 *    was in school but missed a class.
 */
class PeriodAttendanceService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private AttendanceService $daily) {}

    public function mode(): string
    {
        return (string) $this->settings->get($this->tenant->require(), 'attendance.mode', 'daily');
    }

    public function enabled(): bool
    {
        return $this->mode() !== 'daily';
    }

    /** Timetable slots on a date: a teacher's own, or (for mark-all users) every slot / one section's. */
    public function slots(User $user, CarbonImmutable $date, ?int $sectionId = null): Collection
    {
        $session = AcademicSession::current();
        if (! $session) {
            return collect();
        }
        $all = $this->daily->marksAll($user);
        $employee = $user->employee?->id;
        if (! $all && ! $employee) {
            return collect();
        }
        $classIds = SchoolClass::query()->pluck('id');
        $entries = TimetableEntry::query()->where('session_id', $session->id)->where('day_of_week', $date->isoWeekday())
            ->whereIn('section_id', Section::query()->whereIn('class_id', $classIds)->select('id'))
            ->when(! $all, fn ($q) => $q->where('teacher_id', $employee))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->with(['period' => fn ($q) => $q->withoutGlobalScope('branch'), 'subject:id,name', 'section.schoolClass:id,name', 'teacher' => fn ($q) => $q->withoutGlobalScope('branch')->select('id', 'name')])->get();
        $sheets = PeriodAttendanceSheet::query()->whereDate('date', $date->toDateString())->whereIn('section_id', $entries->pluck('section_id'))->get()->keyBy(fn ($s) => $s->section_id.':'.$s->period_id);

        return $entries->sortBy(fn ($e) => [$e->period?->sort_order, $e->section?->schoolClass?->name, $e->section?->name])->values()->map(fn ($e) => [
            'section_id' => $e->section_id, 'period_id' => $e->period_id, 'section' => $e->section?->label(), 'period' => $e->period?->name,
            'time' => substr((string) $e->period?->starts_at, 0, 5).'–'.substr((string) $e->period?->ends_at, 0, 5), 'subject' => $e->subject?->name, 'teacher' => $e->teacher?->name,
            'mine' => $employee && $e->teacher_id === $employee, 'marked' => $sheets->has($e->section_id.':'.$e->period_id) ? $sheets[$e->section_id.':'.$e->period_id]->only(['present', 'absent', 'late', 'leave']) : null,
        ]);
    }

    public function entry(Section $section, CarbonImmutable $date, int $periodId): ?TimetableEntry
    {
        $session = AcademicSession::current();

        return $session ? TimetableEntry::query()->where('session_id', $session->id)->where('section_id', $section->id)->where('day_of_week', $date->isoWeekday())->where('period_id', $periodId)->first() : null;
    }

    public function canMark(User $user, TimetableEntry $entry): bool
    {
        return $this->daily->marksAll($user) || ($user->hasPermission('attendance.mark') && $user->employee && $entry->teacher_id === $user->employee->id);
    }

    /** Suggested status per student: from the day's register if the class teacher already marked it. */
    public function suggestions(Section $section, CarbonImmutable $date): Collection
    {
        $sheet = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->first();

        return $sheet ? $sheet->records()->pluck('status', 'student_id') : collect();
    }

    /** @param array<int|string, string> $marks student id => status */
    public function save(Section $section, CarbonImmutable $date, TimetableEntry $entry, array $marks, User $by): PeriodAttendanceSheet
    {
        $session = AcademicSession::current();
        $today = LocalDate::today();
        if (! $session || $date->gt($today)) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be marked for a future date.']);
        }
        if ($date->lt($today) && ! ($by->is_owner || $by->hasPermission('attendance.edit_locked'))) {
            throw ValidationException::withMessages(['date' => 'Period attendance can be changed only on the same day. Ask the principal or an administrator.']);
        }
        $roster = $this->daily->roster($section, $session, $date)->keyBy('student_id');
        if ($roster->isEmpty()) {
            throw ValidationException::withMessages(['marks' => 'There are no active students in this section on this date.']);
        }
        $allowed = ['present', 'absent', 'late', 'leave'];
        foreach ($marks as $id => $st) {
            if (! $roster->has((int) $id) || ! in_array($st, $allowed, true)) {
                throw ValidationException::withMessages(['marks' => 'The list contains a student who is not in this section, or an unknown status. Reload the page.']);
            }
        }
        if ($roster->keys()->diff(array_map('intval', array_keys($marks)))->isNotEmpty()) {
            throw ValidationException::withMessages(['marks' => 'Mark every student before saving.']);
        }

        return DB::transaction(function () use ($section, $date, $entry, $marks, $by, $session) {
            $sheet = PeriodAttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->where('period_id', $entry->period_id)->lockForUpdate()->first();
            if (! $sheet) {
                $sheet = new PeriodAttendanceSheet(['session_id' => $session->id, 'class_id' => $section->class_id, 'section_id' => $section->id, 'date' => $date->toDateString(), 'period_id' => $entry->period_id]);
                $sheet->forceFill(['branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->whereKey($section->class_id)->value('branch_id')]);
            }
            $counts = array_count_values(array_values($marks));
            $sheet->fill(['subject_id' => $entry->subject_id, 'teacher_id' => $entry->teacher_id, 'taken_by' => $by->id, 'present' => $counts['present'] ?? 0, 'absent' => $counts['absent'] ?? 0, 'late' => $counts['late'] ?? 0, 'leave' => $counts['leave'] ?? 0])->save();
            foreach ($marks as $id => $st) {
                PeriodAttendance::query()->updateOrCreate(['sheet_id' => $sheet->id, 'student_id' => (int) $id], ['date' => $date->toDateString(), 'status' => $st]);
            }
            $sheet->records()->whereNotIn('student_id', array_map('intval', array_keys($marks)))->delete();
            if ($this->mode() === 'period') {
                $this->syncDaily($section, $date, $by);
            }

            return $sheet;
        });
    }

    /**
     * "Period" mode: write the day's register from the periods marked so far.
     * Present (or late) in any period → present/late; on leave in every period → leave; otherwise absent.
     */
    public function syncDaily(Section $section, CarbonImmutable $date, User $by): void
    {
        $rows = PeriodAttendance::query()->whereIn('sheet_id', PeriodAttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->select('id'))->get()->groupBy('student_id');
        if ($rows->isEmpty()) {
            return;
        }
        $sheet = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->first();
        if (! $sheet) {
            $sheet = new AttendanceSheet(['session_id' => AcademicSession::current()?->id, 'class_id' => $section->class_id, 'section_id' => $section->id, 'date' => $date->toDateString(), 'taken_by' => $by->id]);
            $sheet->forceFill(['branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->whereKey($section->class_id)->value('branch_id')])->save();
        }
        $existing = $sheet->records()->pluck('status', 'student_id');
        $newlyAbsent = [];
        foreach ($rows as $sid => $list) {
            $st = $list->pluck('status');
            $status = $st->contains('present') ? 'present' : ($st->contains('late') ? 'late' : ($st->every(fn ($x) => $x === 'leave') ? 'leave' : 'absent'));
            if ($status === 'absent' && ($existing[$sid] ?? null) !== 'absent') {
                $newlyAbsent[] = (int) $sid;
            }
            StudentAttendance::query()->updateOrCreate(['sheet_id' => $sheet->id, 'student_id' => $sid], ['date' => $date->toDateString(), 'status' => $status]);
        }
        $c = $sheet->records()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $sheet->forceFill(['present' => (int) ($c['present'] ?? 0), 'absent' => (int) ($c['absent'] ?? 0), 'late' => (int) ($c['late'] ?? 0), 'leave' => (int) ($c['leave'] ?? 0), 'updated_by' => $by->id])->save();
        if ($newlyAbsent && $date->isSameDay(LocalDate::today()) && $this->settings->get($this->tenant->require(), 'attendance.notify_absent', false)) {
            StudentsMarkedAbsent::dispatch($this->tenant->id(), $sheet->id, $newlyAbsent);
        }
    }

    /** Students in school (daily present/late) but absent in a period — "missed classes". */
    public function missed(string $from, string $to, ?int $sectionId = null): Collection
    {
        $sheetIds = PeriodAttendanceSheet::query()->whereBetween('date', [$from, $to])->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))->pluck('id');
        $absent = PeriodAttendance::query()->whereIn('sheet_id', $sheetIds)->where('status', 'absent')->with(['sheet.period', 'sheet.subject:id,name', 'sheet.teacher:id,name'])->get();
        if ($absent->isEmpty()) {
            return collect();
        }
        $daily = StudentAttendance::query()->whereIn('student_id', $absent->pluck('student_id')->unique())->whereBetween('date', [$from, $to])->whereIn('status', ['present', 'late'])->get()
            ->mapWithKeys(fn ($r) => [$r->student_id.':'.$r->date->toDateString() => true]);
        $names = DB::table('students')->whereIn('id', $absent->pluck('student_id')->unique())->pluck('name', 'id');
        $sections = Section::query()->with('schoolClass:id,name')->whereIn('id', $absent->pluck('sheet.section_id')->unique())->get()->keyBy('id');

        return $absent->filter(fn ($r) => isset($daily[$r->student_id.':'.$r->date->toDateString()]))
            ->sortBy(fn ($r) => [$r->date->toDateString(), $r->sheet->period?->sort_order])->values()
            ->map(fn ($r) => ['date' => $r->date->toDateString(), 'student_id' => $r->student_id, 'student' => $names[$r->student_id] ?? '', 'section' => $sections->get($r->sheet->section_id)?->label(),
                'period' => $r->sheet->period?->name, 'subject' => $r->sheet->subject?->name, 'teacher' => $r->sheet->teacher?->name]);
    }
}
