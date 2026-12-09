<?php

namespace App\Modules\Attendance;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Events\StudentsMarkedAbsent;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceEdit;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StudentAttendance;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Student attendance: who may mark which section, the roster for a day,
 * saving a sheet (with locking and audited edits) and per-student history.
 */
class AttendanceService
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    /** May this user mark every section (not only their own)? */
    public function marksAll(User $user): bool
    {
        return $user->is_owner || $user->hasPermission('attendance.mark_all');
    }

    /**
     * Section ids a user may mark in the current branch: all of them, or —
     * for teachers — sections they are class teacher of, plus sections of
     * classes where they teach a subject this session.
     *
     * @return Collection<int, int>|null null = every section
     */
    public function markableSectionIds(User $user, ?AcademicSession $session): ?Collection
    {
        if ($this->marksAll($user)) {
            return null;
        }
        if (! $user->hasPermission('attendance.mark')) {
            return collect();
        }
        $employeeId = $user->employee?->id;
        if (! $employeeId) {
            return collect();
        }
        $own = Section::query()->where('class_teacher_id', $employeeId)->pluck('id');
        $classIds = $session ? DB::table('class_subjects')->where('institution_id', $this->tenant->id())->where('session_id', $session->id)->where('teacher_id', $employeeId)->pluck('class_id') : collect();
        $taught = $classIds->isEmpty() ? collect() : Section::query()->whereIn('class_id', $classIds)->pluck('id');

        return $own->merge($taught)->unique()->values();
    }

    /** The section's class must belong to the active branch. */
    public function inBranch(Section $section): bool
    {
        return SchoolClass::query()->whereKey($section->class_id)->exists();
    }

    public function canMark(User $user, Section $section, ?AcademicSession $session): bool
    {
        if (! $this->inBranch($section)) {
            return false;
        }
        $ids = $this->markableSectionIds($user, $session);

        return $ids === null || $ids->contains($section->id);
    }

    /** Is the date a working day in Settings → School day? */
    public function isWorkingDay(CarbonImmutable $date): bool
    {
        $days = (array) $this->settings->get($this->tenant->require(), 'academic.working_days', [1, 2, 3, 4, 5, 6]);

        return in_array($date->dayOfWeekIso, array_map('intval', $days), true);
    }

    /**
     * Active students of the section on that date, in roll order.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public function roster(Section $section, AcademicSession $session, CarbonImmutable $date): Collection
    {
        return StudentEnrollment::query()
            ->where('session_id', $session->id)->where('section_id', $section->id)->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')->where('status', 'active')->whereDate('admission_date', '<=', $date->toDateString()))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')->with('photo')])
            ->get()
            ->sortBy(fn ($e) => [$e->roll_no ?? PHP_INT_MAX, $e->student->name])
            ->values();
    }

    /**
     * For each student: the last few marked days before $date, absences this
     * month and the current run of consecutive absences.
     *
     * @param  list<int>  $studentIds
     * @return array{days: list<string>, students: array<int, array{recent: array<string, string>, month_absent: int, streak: int}>}
     */
    public function context(Section $section, array $studentIds, CarbonImmutable $date, int $days = 6): array
    {
        $previous = AttendanceSheet::query()->where('section_id', $section->id)->where('date', '<', $date->toDateString())
            ->orderByDesc('date')->limit(30)->pluck('date', 'id');
        $recentDays = $previous->take($days)->map(fn ($d) => $d->toDateString())->values()->reverse()->values()->all();

        $records = $previous->isEmpty() || $studentIds === [] ? collect() : StudentAttendance::query()
            ->whereIn('sheet_id', $previous->keys())->whereIn('student_id', $studentIds)
            ->get(['student_id', 'date', 'status'])->groupBy('student_id');

        $monthAbsent = StudentAttendance::query()->whereIn('student_id', $studentIds)->where('status', 'absent')
            ->whereBetween('date', [$date->startOfMonth()->toDateString(), $date->toDateString()])
            ->where('date', '<', $date->toDateString())
            ->selectRaw('student_id, count(*) c')->groupBy('student_id')->pluck('c', 'student_id');

        $out = [];
        foreach ($studentIds as $id) {
            $byDate = ($records[$id] ?? collect())->mapWithKeys(fn ($r) => [$r->date->toDateString() => $r->status]);
            $streak = 0;
            foreach ($previous as $d) { // newest first
                $s = $byDate[$d->toDateString()] ?? null;
                if ($s === null) {
                    continue; // not enrolled / not marked that day
                }
                if ($s !== 'absent') {
                    break;
                }
                $streak++;
            }
            $out[$id] = [
                'recent' => array_filter(array_combine($recentDays, array_map(fn ($d) => $byDate[$d] ?? null, $recentDays)) ?: []),
                'month_absent' => (int) ($monthAbsent[$id] ?? 0),
                'streak' => $streak,
            ];
        }

        return ['days' => $recentDays, 'students' => $out];
    }

    /**
     * Save (or correct) a section's attendance for one day.
     *
     * @param  array<int|string, array{status: string, remark?: string|null}>  $marks
     */
    public function save(Section $section, AcademicSession $session, CarbonImmutable $date, array $marks, User $by, ?string $reason = null): AttendanceSheet
    {
        $today = LocalDate::today();
        if ($date->greaterThan($today)) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be marked for a future date.']);
        }
        if ($date->lt(CarbonImmutable::parse($session->starts_on)) || $date->gt(CarbonImmutable::parse($session->ends_on))) {
            throw ValidationException::withMessages(['date' => "This date is outside session {$session->name}."]);
        }
        $allowLate = (bool) $this->settings->get($this->tenant->require(), 'attendance.allow_late', true);
        $roster = $this->roster($section, $session, $date)->keyBy('student_id');
        if ($roster->isEmpty()) {
            throw ValidationException::withMessages(['marks' => 'There are no active students in this section on this date.']);
        }
        foreach ($marks as $id => $m) {
            if (! $roster->has((int) $id)) {
                throw ValidationException::withMessages(['marks' => 'The list contains a student who is not in this section. Reload the page.']);
            }
            if (! array_key_exists($m['status'] ?? '', StudentAttendance::STATUSES) || (! $allowLate && $m['status'] === 'late')) {
                throw ValidationException::withMessages(['marks' => 'Choose present, absent'.($allowLate ? ', late' : '').' or leave for every student.']);
            }
        }
        $missing = $roster->keys()->diff(array_map('intval', array_keys($marks)));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['marks' => 'Mark every student before saving ('.$missing->count().' left).']);
        }

        return DB::transaction(function () use ($section, $session, $date, $marks, $by, $reason) {
            /** @var AttendanceSheet|null $sheet */
            $sheet = AttendanceSheet::query()->where('section_id', $section->id)->whereDate('date', $date->toDateString())->lockForUpdate()->first();
            $isNew = $sheet === null;
            $locked = $sheet?->locked_at !== null;

            if ($locked) {
                if (! ($by->is_owner || $by->hasPermission('attendance.edit_locked'))) {
                    throw ValidationException::withMessages(['marks' => 'This attendance has been submitted and is locked. Ask the principal or an administrator to correct it.']);
                }
                if (blank($reason)) {
                    throw ValidationException::withMessages(['reason' => 'Give a reason for changing submitted attendance.']);
                }
            }

            if ($sheet === null) {
                $sheet = new AttendanceSheet(['session_id' => $session->id, 'class_id' => $section->class_id, 'section_id' => $section->id, 'date' => $date->toDateString(), 'taken_by' => $by->id]);
                $sheet->forceFill(['branch_id' => SchoolClass::query()->withoutGlobalScope('branch')->whereKey($section->class_id)->value('branch_id')])->save();
            }
            $existing = $isNew ? collect() : $sheet->records()->get()->keyBy('student_id');
            $newlyAbsent = [];

            foreach ($marks as $id => $m) {
                $id = (int) $id;
                $remark = isset($m['remark']) ? mb_substr(trim((string) $m['remark']), 0, 150) ?: null : null;
                $row = $existing[$id] ?? null;
                if ($row && $row->status === $m['status'] && $row->remark === $remark) {
                    continue;
                }
                if ($row && $locked && $row->status !== $m['status']) {
                    AttendanceEdit::query()->create(['sheet_id' => $sheet->id, 'student_id' => $id, 'from_status' => $row->status, 'to_status' => $m['status'], 'reason' => mb_substr((string) $reason, 0, 255), 'user_id' => $by->id]);
                }
                if ($m['status'] === 'absent' && $row?->status !== 'absent') {
                    $newlyAbsent[] = $id;
                }
                StudentAttendance::query()->updateOrCreate(['sheet_id' => $sheet->id, 'student_id' => $id], ['date' => $date->toDateString(), 'status' => $m['status'], 'remark' => $remark]);
            }
            // Students no longer on the roster (e.g. withdrawn since) are dropped from an edited sheet.
            if (! $isNew) {
                $sheet->records()->whereNotIn('student_id', array_map('intval', array_keys($marks)))->delete();
            }

            $counts = $sheet->records()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
            $lock = (bool) $this->settings->get($this->tenant->require(), 'attendance.lock_after_submit', true);
            $sheet->fill([
                'present' => (int) ($counts['present'] ?? 0), 'absent' => (int) ($counts['absent'] ?? 0), 'late' => (int) ($counts['late'] ?? 0), 'leave' => (int) ($counts['leave'] ?? 0),
                'locked_at' => $lock ? ($sheet->locked_at ?? now()) : null,
                'updated_by' => $isNew ? null : $by->id,
            ])->save();

            // Hook for absence SMS (Phase 10 adds the sender). Only for same-day marking.
            if ($newlyAbsent !== [] && $date->isSameDay(LocalDate::today()) && $this->settings->get($this->tenant->require(), 'attendance.notify_absent', false)) {
                StudentsMarkedAbsent::dispatch($this->tenant->require()->id, $sheet->id, $newlyAbsent);
            }

            return $sheet;
        });
    }

    /**
     * Totals for one student over a period (or the whole session).
     *
     * @return array{present: int, absent: int, late: int, leave: int, total: int, percent: float|null}
     */
    public function studentTotals(int $studentId, ?string $from = null, ?string $to = null): array
    {
        $q = StudentAttendance::query()->where('student_id', $studentId);
        if ($from) {
            $q->where('date', '>=', $from);
        }
        if ($to) {
            $q->where('date', '<=', $to);
        }
        $c = $q->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return self::totals($c->all());
    }

    /** @param  array<string, int|string>  $c  @return array{present: int, absent: int, late: int, leave: int, total: int, percent: float|null} */
    public static function totals(array $c): array
    {
        $p = (int) ($c['present'] ?? 0);
        $a = (int) ($c['absent'] ?? 0);
        $l = (int) ($c['late'] ?? 0);
        $lv = (int) ($c['leave'] ?? 0);
        $t = $p + $a + $l + $lv;

        return ['present' => $p, 'absent' => $a, 'late' => $l, 'leave' => $lv, 'total' => $t, 'percent' => $t ? round(($p + $l) * 100 / $t, 1) : null];
    }
}
