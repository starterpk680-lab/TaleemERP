<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\LeaveRequest;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $date = $request->query('date', date('Y-m-d'));
        $type = $request->query('attendee_type', 'student');

        $records = AttendanceRecord::where('attendance_date', $date)
            ->where('attendee_type', $type)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get();

        return response()->json(['data' => $records]);
    }

    public function markBulk(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'attendee_type' => ['required', 'in:student,employee'],
            'attendance_date' => ['required', 'date'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.attendee_id' => ['required', 'integer'],
            'entries.*.status' => ['required', 'in:present,absent,late,half_day,leave'],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        foreach ($validated['entries'] as $entry) {
            AttendanceRecord::updateOrCreate(
                [
                    'attendee_type' => $validated['attendee_type'],
                    'attendee_id' => $entry['attendee_id'],
                    'attendance_date' => $validated['attendance_date'],
                ],
                [
                    'branch_id' => $branchId,
                    'status' => $entry['status'],
                    'remarks' => $entry['remarks'] ?? null,
                    'marked_by' => $request->user()->id,
                ]
            );
        }

        return response()->json(['message' => 'Attendance saved successfully.']);
    }

    public function leaves(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $leaves = LeaveRequest::when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->latest()
            ->paginate(15);

        return response()->json($leaves);
    }

    public function storeLeave(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'requester_type' => ['required', 'in:student,employee'],
            'requester_id' => ['required', 'integer'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $leave = LeaveRequest::create([
            ...$validated,
            'branch_id' => $branchId,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Leave request submitted.', 'data' => $leave], 201);
    }

    public function reviewLeave(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $leave = LeaveRequest::findOrFail($id);
        $leave->update(['status' => $validated['status'], 'reviewed_by' => $request->user()->id]);
        $this->audit->record('update', 'LeaveRequest', $leave->id, null, $validated, $leave->institution_id, $leave->branch_id, $request);

        return response()->json(['message' => 'Leave request updated.', 'data' => $leave]);
    }
}
