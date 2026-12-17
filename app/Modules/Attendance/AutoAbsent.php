<?php

namespace App\Modules\Attendance;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Section;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Employee;
use App\Models\Extras\Event;
use App\Models\Hr\LeaveApplication;
use App\Models\Institution;
use App\Models\Students\StudentEnrollment;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Settings → Attendance → "Mark unmarked days as absent".
 *
 * At the school's chosen time (default 6 pm) every working day, students in a section whose
 * register was not taken, and staff with no attendance, are marked absent with the remark
 * "Not marked (absent automatically)". Holidays (Calendar events of type Holiday), days off,
 * staff on approved leave, and people who had not joined yet or had left are skipped.
 * No absence SMS is sent for these. The marks can be corrected like any other.
 *
 * Only days from when the setting was switched on are filled (never older history), and
 * a missed day (server down) is caught up for up to 7 days.
 */
class AutoAbsent
{
    public const REMARK = 'Not marked (absent automatically)';

    private const CATCH_UP_DAYS = 7;

    /** @var array<string, bool> */
    private array $holidays = [];

    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private AttendanceService $attendance) {}

    /** Scheduler entry (every 15 minutes). @return int rows marked */
    public static function runDue(?CarbonImmutable $now = null): int
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('taleem.timezone', 'Asia/Karachi'));
        $settings = app(InstitutionSettings::class);
        $marked = 0;
        foreach (Institution::query()->where('status', 'active')->get() as $school) {
            $cfg = $settings->all($school)['attendance'];
            if (! $cfg['auto_absent_students'] && ! $cfg['auto_absent_staff']) {
                continue;
            }
            try {
                $marked += app(TenantContext::class)->runAs($school, fn () => app(self::class)->forSchool($cfg, $now));
            } catch (\Throwable $e) {
                Log::error("Auto-absent failed for school {$school->id}: {$e->getMessage()}");
            }
        }

        return $marked;
    }

    /** @param array<string, mixed> $cfg the school's attendance settings */
    public function forSchool(array $cfg, CarbonImmutable $now): int
    {
        [$h, $m] = array_map('intval', explode(':', (string) $cfg['auto_absent_at']));
        $today = LocalDate::today();
        $last = $now->lt($now->setTime($h, $m)) ? $today->subDay() : $today; // today only once the time has passed
        $first = $today->subDays(self::CATCH_UP_DAYS);
        if (filled($cfg['auto_absent_since'])) {
            $since = CarbonImmutable::createFromFormat('!Y-m-d', (string) $cfg['auto_absent_since']);
            $first = $since->gt($first) ? $since : $first;
        }

        $marked = 0;
        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            if (! $this->attendance->isWorkingDay($d)) {
                continue;
            }
            if ($cfg['auto_absent_students']) {
                $marked += $this->students($d);
            }
            if ($cfg['auto_absent_staff']) {
                $marked += $this->staff($d);
            }
        }

        return $marked;
    }

    /** Sections with no register for the day: everyone on the roster absent. */
    public function students(CarbonImmutable $date): int
    {
        $session = AcademicSession::query()->whereDate('starts_on', '<=', $date->toDateString())->whereDate('ends_on', '>=', $date->toDateString())->first();
        if (! $session) {
            return 0;
        }
        $taken = AttendanceSheet::query()->withoutGlobalScope('branch')->whereDate('date', $date->toDateString())->pluck('section_id')->all();
        $sectionIds = StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')
            ->whereNotIn('section_id', $taken)->distinct()->pluck('section_id');
        $marked = 0;
        foreach (Section::query()->withoutGlobalScope('branch')->with(['schoolClass' => fn ($q) => $q->withoutGlobalScope('branch')])->whereIn('id', $sectionIds)->get() as $section) {
            $branchId = $section->schoolClass?->branch_id;
            if (! $branchId || $this->holiday($date, $branchId, 'students')) {
                continue;
            }
            $roster = $this->attendance->roster($section, $session, $date);
            if ($roster->isEmpty()) {
                continue;
            }
            $marked += DB::transaction(function () use ($section, $session, $date, $roster, $branchId) {
                // Someone may have marked it meanwhile; the (section, date) key keeps it to one register.
                if (AttendanceSheet::query()->withoutGlobalScope('branch')->where('section_id', $section->id)->whereDate('date', $date->toDateString())->lockForUpdate()->exists()) {
                    return 0;
                }
                $lock = (bool) $this->settings->get($this->tenant->require(), 'attendance.lock_after_submit', true);
                $sheet = new AttendanceSheet(['session_id' => $session->id, 'class_id' => $section->class_id, 'section_id' => $section->id, 'date' => $date->toDateString(), 'taken_by' => null]);
                $sheet->forceFill(['branch_id' => $branchId, 'absent' => $roster->count(), 'locked_at' => $lock ? now() : null])->save();
                $now = now();
                StudentAttendance::query()->insert($roster->map(fn ($e) => [
                    'institution_id' => $this->tenant->require()->id, 'sheet_id' => $sheet->id, 'student_id' => $e->student_id,
                    'date' => $date->toDateString(), 'status' => 'absent', 'remark' => self::REMARK, 'created_at' => $now, 'updated_at' => $now,
                ])->all());

                return $roster->count();
            });
        }

        return $marked;
    }

    /** Working staff with no attendance for the day: absent. */
    public function staff(CarbonImmutable $date): int
    {
        $d = $date->toDateString();
        $markedIds = StaffAttendance::query()->withoutGlobalScope('branch')->whereDate('date', $d)->pluck('employee_id')->all();
        $onLeave = LeaveApplication::query()->where('status', 'approved')->whereDate('from_date', '<=', $d)->whereDate('to_date', '>=', $d)->pluck('employee_id')->all();
        $people = Employee::query()->withoutGlobalScope('branch')
            ->whereNotIn('id', [...$markedIds, ...$onLeave])
            ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($w) => $w->whereNotNull('leaving_date')->whereDate('leaving_date', '>=', $d)))
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $d))
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhereDate('leaving_date', '>=', $d))
            ->get(['id', 'branch_id']);
        $now = now();
        $rows = $people->reject(fn ($e) => ! $e->branch_id || $this->holiday($date, $e->branch_id, 'staff'))
            ->map(fn ($e) => [
                'institution_id' => $this->tenant->require()->id, 'branch_id' => $e->branch_id, 'employee_id' => $e->id, 'date' => $d,
                'status' => 'absent', 'remark' => self::REMARK, 'marked_by' => null, 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all();

        // (employee, date) is unique: anything marked meanwhile is kept as it is.
        return $rows === [] ? 0 : StaffAttendance::query()->insertOrIgnore($rows);
    }

    /** A Calendar holiday for everyone (or this group) in this branch or the whole school. */
    private function holiday(CarbonImmutable $date, int $branchId, string $who): bool
    {
        $key = "{$date->toDateString()}|{$branchId}|{$who}";

        return $this->holidays[$key] ??= Event::query()->withoutGlobalScope('branch')->where('type', 'holiday')
            ->whereIn('audience', ['everyone', $who, ...($who === 'students' ? ['parents'] : [])])
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereDate('ends_on', '>=', $date->toDateString())->orWhere(fn ($w) => $w->whereNull('ends_on')->whereDate('starts_on', $date->toDateString())))
            ->exists();
    }
}
