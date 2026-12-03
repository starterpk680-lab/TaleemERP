<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Notification;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SubscriptionLifecycleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InstitutionApplicationController extends Controller
{
    public function __construct(
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly AuditLogService $audit
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = InstitutionApplication::query();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('institution_name', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $sortBy = in_array($request->query('sort_by'), ['created_at', 'institution_name', 'status'], true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = $request->query('sort_dir') === 'asc' ? 'asc' : 'desc';

        return response()->json($query->orderBy($sortBy, $sortDir)->paginate(15));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'slug' => ['nullable', 'string', 'min:3', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'plan_id' => ['nullable', 'exists:subscription_plans,id'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = DB::transaction(function () use ($id, $validated, $request) {
            $application = InstitutionApplication::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($application->status !== 'pending') {
                return ['error' => 'Application has already been reviewed.', 'status' => 422];
            }

            $slug = Str::slug($validated['slug'] ?? $application->slug);
            if (Institution::where('slug', $slug)->exists()) {
                return ['error' => 'Slug is already taken by an existing institution.', 'status' => 422];
            }

            $planId = $validated['plan_id']
                ?? $application->requested_plan_id
                ?? SubscriptionPlan::orderBy('sort_order')->value('id');

            $institution = Institution::create([
                'name' => $application->institution_name,
                'slug' => $slug,
                'institution_type' => $application->institution_type,
                'email' => $application->email,
                'phone' => $application->phone,
                'city' => $application->city,
                'currency' => 'PKR',
                'status' => 'active',
            ]);

            $mainBranch = Branch::create([
                'institution_id' => $institution->id,
                'name' => 'Main Campus',
                'code' => 'MAIN',
                'phone' => $application->phone,
                'is_main' => true,
                'status' => 'active',
            ]);

            $ownerRole = Role::where('slug', 'institution_owner')->firstOrFail();
            $tempPassword = Str::random(12);

            $owner = User::create([
                'institution_id' => $institution->id,
                'default_branch_id' => $mainBranch->id,
                'role_id' => $ownerRole->id,
                'name' => $application->owner_name,
                'email' => $application->email,
                'phone' => $application->phone,
                'password' => Hash::make($tempPassword),
                'is_active' => true,
                'email_verified_at' => Carbon::now(),
            ]);

            // Activate 7-day free trial ONLY after approval
            $subscription = $this->lifecycle->activateTrial($institution, (int) $planId);

            $application->update([
                'slug' => $slug,
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => Carbon::now(),
                'internal_notes' => $validated['internal_notes'] ?? $application->internal_notes,
            ]);

            Notification::create([
                'user_id' => $owner->id,
                'institution_id' => $institution->id,
                'title' => 'Application Approved — 7-Day Trial Active',
                'message' => "Your workspace yourdomain.store/app/{$slug} is live with a 7-day free trial.",
                'type' => 'application_approved',
            ]);

            $this->audit->record(
                'approve',
                'InstitutionApplication',
                $application->id,
                ['status' => 'pending'],
                ['status' => 'approved', 'institution_id' => $institution->id, 'trial_ends_at' => $subscription->trial_ends_at],
                $institution->id,
                $mainBranch->id,
                $request
            );

            return [
                'institution' => $institution,
                'subscription' => $subscription,
                'owner_email' => $owner->email,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Application approved, institution workspace created, and 7-day trial activated.',
            'data' => $result,
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = InstitutionApplication::findOrFail($id);
        if ($application->status !== 'pending') {
            return response()->json(['message' => 'Application has already been reviewed.'], 422);
        }

        $application->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'internal_notes' => $validated['internal_notes'] ?? $application->internal_notes,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => Carbon::now(),
        ]);

        $this->audit->record(
            'reject',
            'InstitutionApplication',
            $application->id,
            ['status' => 'pending'],
            ['status' => 'rejected', 'rejection_reason' => $validated['rejection_reason']],
            null,
            null,
            $request
        );

        return response()->json([
            'message' => 'Application rejected.',
            'data' => $application->fresh(),
        ]);
    }
}
