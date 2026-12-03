<?php

namespace App\Http\Controllers\Api\V1\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SuperAdminDashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $totalInstitutions = Institution::count();
        $pendingApplications = InstitutionApplication::where('status', 'pending')->count();
        $activeSubscriptions = Subscription::where('status', 'active')->count();
        $trialSubscriptions = Subscription::where('status', 'trial')->count();
        $graceSubscriptions = Subscription::where('status', 'grace_period')->count();
        $readOnlySubscriptions = Subscription::where('status', 'read_only')->count();
        $pendingPayments = SubscriptionPayment::where('status', 'pending')->count();
        $totalRevenuePkr = (float) SubscriptionPayment::where('status', 'approved')->sum('amount');

        $monthlyRevenue = SubscriptionPayment::where('status', 'approved')
            ->select(
                DB::raw("DATE_FORMAT(verified_at, '%Y-%m') as month"),
                DB::raw('SUM(amount) as revenue_pkr'),
                DB::raw('COUNT(*) as payments_count')
            )
            ->groupBy('month')
            ->orderBy('month')
            ->limit(12)
            ->get();

        $recentLogs = AuditLog::latest()->limit(10)->get();

        return response()->json([
            'data' => [
                'kpis' => [
                    'total_institutions' => $totalInstitutions,
                    'pending_applications' => $pendingApplications,
                    'active_subscriptions' => $activeSubscriptions,
                    'trial_subscriptions' => $trialSubscriptions,
                    'grace_subscriptions' => $graceSubscriptions,
                    'read_only_subscriptions' => $readOnlySubscriptions,
                    'pending_payments' => $pendingPayments,
                    'total_revenue_pkr' => $totalRevenuePkr,
                ],
                'monthly_revenue' => $monthlyRevenue,
                'recent_logs' => $recentLogs,
            ],
        ]);
    }
}
