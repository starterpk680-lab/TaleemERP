<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Student;
use App\Models\StudentFeeAgreement;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstitutionDashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $institution = app('current_institution');
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $subscription = $institution->subscription()->with('plan')->first();

        $studentQuery = Student::query();
        $feeQuery = StudentFeeAgreement::where('is_current', true);

        if ($branchId) {
            $studentQuery->where('branch_id', $branchId);
            $feeQuery->where('branch_id', $branchId);
        }

        $totalStudents = (clone $studentQuery)->count();
        $enrolledStudents = (clone $studentQuery)->where('admission_status', 'enrolled')->count();
        $pendingAdmissions = (clone $studentQuery)->where('admission_status', 'pending')->count();
        $expectedMonthlyPkr = (float) $feeQuery->sum('computed_monthly_total');

        $daysRemaining = null;
        if ($subscription) {
            $targetDate = $subscription->status === 'trial'
                ? $subscription->trial_ends_at
                : $subscription->ends_at;
            if ($targetDate) {
                $daysRemaining = max(0, (int) Carbon::now()->diffInDays($targetDate, false));
            }
        }

        return response()->json([
            'data' => [
                'institution' => $institution,
                'active_branch_id' => $branchId,
                'branches' => Branch::orderByDesc('is_main')->get(),
                'subscription' => [
                    'status' => $subscription?->status,
                    'plan_name' => $subscription?->plan?->name,
                    'days_remaining' => $daysRemaining,
                    'trial_ends_at' => $subscription?->trial_ends_at,
                    'ends_at' => $subscription?->ends_at,
                    'grace_ends_at' => $subscription?->grace_ends_at,
                    'is_read_only' => $subscription?->status === 'read_only',
                ],
                'kpis' => [
                    'total_students' => $totalStudents,
                    'enrolled_students' => $enrolledStudents,
                    'pending_admissions' => $pendingAdmissions,
                    'branches_count' => Branch::where('status', 'active')->count(),
                    'expected_monthly_pkr' => $expectedMonthlyPkr,
                ],
                'recent_logs' => AuditLog::where('institution_id', $institution->id)->latest()->limit(8)->get(),
            ],
        ]);
    }

    // Allowed even when subscription is in read_only mode
    public function submitRenewalPayment(Request $request): JsonResponse
    {
        $institution = app('current_institution');
        $subscription = $institution->subscription;

        $validated = $request->validate([
            'plan_id' => ['required', 'exists:subscription_plans,id'],
            'billing_cycle' => ['required', 'in:monthly,yearly'],
            'payment_method' => ['required', 'in:jazzcash,easypaisa,bank_transfer'],
            'transaction_ref' => ['required', 'string', 'min:4', 'max:150'],
            'proof' => ['nullable', 'file', 'mimes:png,jpg,jpeg,pdf', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = SubscriptionPlan::findOrFail($validated['plan_id']);
        $amount = $validated['billing_cycle'] === 'yearly' ? $plan->price_yearly_pkr : $plan->price_monthly_pkr;

        $proofPath = $request->hasFile('proof')
            ? $request->file('proof')->store("payment-proofs/{$institution->id}", 'local')
            : null;

        $payment = SubscriptionPayment::create([
            'institution_id' => $institution->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'billing_cycle' => $validated['billing_cycle'],
            'amount' => $amount,
            'currency' => 'PKR',
            'payment_method' => $validated['payment_method'],
            'transaction_ref' => $validated['transaction_ref'],
            'proof_path' => $proofPath,
            'status' => 'pending',
            'submitted_by' => $request->user()->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'message' => 'Payment submitted for Super Admin verification.',
            'data' => $payment,
        ], 201);
    }
}
