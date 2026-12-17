<?php

namespace App\Http\Controllers\Tenant\Attendance;

use App\Core\Records\RecordLock;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Attendance\StaffAttendance;
use App\Models\Employee;
use App\Modules\Attendance\AttendanceService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Daily staff attendance for the active branch (check-in/out optional). */
class StaffAttendanceController extends Controller
{
    public function __construct(private TenantContext $tenant, private RecordLock $lock) {}

    /** Staff attendance for a day. The app (GET /api/v1/admin/staff-attendance) gets the same data as JSON. */
    public function index(Request $request, AttendanceService $attendance): Response|JsonResponse
    {
        $date = AttendanceController::date($request->query('date'));
        $records = StaffAttendance::query()->whereDate('date', $date->toDateString())->get()->keyBy('employee_id');
        $staff = $this->staffOn($date);

        return $this->respondPage($request, 'tenant/attendance/staff', [
            'date' => $date->toDateString(),
            'today' => LocalDate::today()->toDateString(),
            'workingDay' => $attendance->isWorkingDay($date),
            'staff' => $staff->map(fn (Employee $e) => [
                'id' => $e->id, 'name' => $e->name, 'employee_no' => $e->employee_no, 'designation' => $e->designation, 'is_teacher' => (bool) $e->is_teacher,
                'status' => $records[$e->id]->status ?? null,
                'check_in' => isset($records[$e->id]) ? substr((string) $records[$e->id]->check_in, 0, 5) ?: null : null,
                'check_out' => isset($records[$e->id]) ? substr((string) $records[$e->id]->check_out, 0, 5) ?: null : null,
                'remark' => $records[$e->id]->remark ?? null,
                'locked' => isset($records[$e->id]) && $this->lock->isLocked('staff_attendance', $records[$e->id]->created_at),
            ])->values(),
            'lockRule' => $this->lock->info('staff_attendance', $request->user()),
            'statuses' => StaffAttendance::STATUSES,
            'marked' => $records->isNotEmpty(),
            'canMark' => $request->user()->is_owner || $request->user()->hasPermission('staff_attendance.mark'),
        ]);
    }

    /** Saves staff attendance. The app posts here too (POST /api/v1/admin/staff-attendance). */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'rows' => ['required', 'array', 'max:1000'],
            'rows.*.status' => ['required', Rule::in(array_keys(StaffAttendance::STATUSES))],
            'rows.*.check_in' => ['nullable', 'date_format:H:i'],
            'rows.*.check_out' => ['nullable', 'date_format:H:i'],
            'rows.*.remark' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        if ($date->gt(LocalDate::today())) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be marked for a future date.']);
        }
        $allowed = $this->staffOn($date)->pluck('id')->flip();
        foreach ($data['rows'] as $id => $row) {
            if (! isset($allowed[(int) $id])) {
                throw ValidationException::withMessages(['rows' => 'The list contains someone who is not active staff in this branch. Reload the page.']);
            }
            if (! empty($row['check_in']) && ! empty($row['check_out']) && $row['check_out'] <= $row['check_in']) {
                throw ValidationException::withMessages(["rows.{$id}.check_out" => 'Check-out must be after check-in.']);
            }
        }

        // Rows that are locked (Settings → Record locking) and would change.
        $existing = StaffAttendance::query()->whereDate('date', $data['date'])->whereIn('employee_id', array_map('intval', array_keys($data['rows'])))->get()->keyBy('employee_id');
        $lockedChanges = collect($data['rows'])->filter(function ($row, $id) use ($existing) {
            $old = $existing[(int) $id] ?? null;

            return $old && $this->lock->isLocked('staff_attendance', $old->created_at) && (
                $old->status !== $row['status'] || substr((string) $old->check_in, 0, 5) !== (string) ($row['check_in'] ?? '')
                || substr((string) $old->check_out, 0, 5) !== (string) ($row['check_out'] ?? '') || (string) $old->remark !== (string) ($row['remark'] ?? ''));
        });
        if ($lockedChanges->isNotEmpty()) {
            $names = Employee::query()->whereIn('id', $lockedChanges->keys())->pluck('name', 'id');
            $this->lock->guard('staff_attendance', $existing[(int) $lockedChanges->keys()->first()]->created_at, $request->user(), $data['reason'] ?? null, null,
                $data['date'].' — '.$lockedChanges->map(fn ($row, $id) => ($names[$id] ?? "#{$id}").': '.($existing[(int) $id]->status).' → '.$row['status'])->implode(', '));
        }

        DB::transaction(function () use ($data, $request, $existing) {
            foreach ($data['rows'] as $id => $row) {
                $old = $existing[(int) $id] ?? null;
                if ($old && $old->status === $row['status'] && substr((string) $old->check_in, 0, 5) === (string) ($row['check_in'] ?? '') && substr((string) $old->check_out, 0, 5) === (string) ($row['check_out'] ?? '') && (string) $old->remark === (string) ($row['remark'] ?? '')) {
                    continue; // unchanged: keep who marked it and when
                }
                StaffAttendance::query()->updateOrCreate(
                    ['employee_id' => (int) $id, 'date' => $data['date']],
                    ['status' => $row['status'], 'check_in' => $row['check_in'] ?? null, 'check_out' => $row['check_out'] ?? null, 'remark' => $row['remark'] ?? null, 'marked_by' => $request->user()->id],
                );
            }
        });
        $present = collect($data['rows'])->whereIn('status', ['present', 'late', 'half_day'])->count();

        return $this->respondDone($request, "Staff attendance saved: {$present} of ".count($data['rows']).' present.', ['present' => $present, 'total' => count($data['rows'])],
            redirect()->route('tenant.attendance.staff', ['institution' => $this->tenant->require()->slug, 'date' => $data['date']]));
    }

    /** Active staff of this branch who had joined by that date. */
    private function staffOn(CarbonImmutable $date)
    {
        return Employee::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $date->toDateString()))
            ->orderByDesc('is_teacher')->orderBy('name')->get();
    }
}
