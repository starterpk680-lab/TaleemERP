<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactInquiry;
use App\Models\Coupon;
use App\Models\Notification;
use App\Models\PlatformAnnouncement;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperationsController extends Controller
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::with(['role', 'institution']);
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'users' => $query->latest()->paginate(15),
            'roles' => Role::whereNull('institution_id')->get(),
        ]);
    }

    public function toggleUserStatus(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $user->update(['is_active' => !$user->is_active]);
        $this->audit->record('update', 'User', $user->id, null, ['is_active' => $user->is_active], null, null, $request);

        return response()->json(['message' => 'User status updated.', 'data' => $user]);
    }

    public function tickets(Request $request): JsonResponse
    {
        $query = SupportTicket::with(['institution', 'replies']);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest()->paginate(15));
    }

    public function replyTicket(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string'],
            'status' => ['nullable', 'in:open,in_progress,resolved,closed'],
            'is_internal_note' => ['boolean'],
        ]);

        $ticket = SupportTicket::findOrFail($id);
        $reply = SupportTicketReply::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'message' => $validated['message'],
            'is_internal_note' => $validated['is_internal_note'] ?? false,
        ]);

        if (!empty($validated['status'])) {
            $ticket->update(['status' => $validated['status']]);
        }

        return response()->json(['message' => 'Ticket updated.', 'data' => $reply]);
    }

    public function announcements(): JsonResponse
    {
        return response()->json(['data' => PlatformAnnouncement::latest()->get()]);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string'],
            'type' => ['required', 'in:info,warning,maintenance'],
            'target_audience' => ['required', 'in:all,trial,active,grace_period,read_only'],
            'is_published' => ['boolean'],
        ]);

        $item = PlatformAnnouncement::create([
            ...$validated,
            'published_at' => ($validated['is_published'] ?? true) ? Carbon::now() : null,
        ]);

        return response()->json(['message' => 'Announcement published.', 'data' => $item], 201);
    }

    public function notifications(): JsonResponse
    {
        return response()->json(Notification::latest()->paginate(20));
    }

    public function coupons(): JsonResponse
    {
        return response()->json(['data' => Coupon::latest()->get()]);
    }

    public function storeCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:coupons,code'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'valid_until' => ['nullable', 'date'],
        ]);

        $coupon = Coupon::create([
            ...$validated,
            'code' => strtoupper($validated['code']),
            'is_active' => true,
        ]);

        return response()->json(['message' => 'Coupon created.', 'data' => $coupon], 201);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::query();
        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        return response()->json($query->latest()->paginate(25));
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => PlatformSetting::all()->groupBy('group')]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*.group' => ['required', 'string', 'max:60'],
            'settings.*.key' => ['required', 'string', 'max:100'],
            'settings.*.value' => ['nullable', 'string'],
        ]);

        foreach ($validated['settings'] as $item) {
            PlatformSetting::updateOrCreate(
                ['key' => $item['key']],
                ['group' => $item['group'], 'value' => $item['value']]
            );
        }

        $this->audit->record('update', 'PlatformSetting', null, null, $validated['settings'], null, null, $request);

        return response()->json(['message' => 'Platform settings saved.']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->name = $validated['name'];
        $user->phone = $validated['phone'] ?? $user->phone;
        if (!empty($validated['password'])) {
            $user->password = $validated['password'];
        }
        $user->save();

        return response()->json(['message' => 'Profile updated.', 'data' => $user]);
    }
}
