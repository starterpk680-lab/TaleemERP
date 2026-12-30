<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Plan;
use App\Models\QuotationRequest;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // Cached briefly so dashboard visits never run heavy queries repeatedly.
        $stats = Cache::remember('admin.dashboard.stats.v2', 60, function () {
            $byStatus = Institution::query()->where('status', 'active')->selectRaw('subscription_status, count(*) as total')->groupBy('subscription_status')->pluck('total', 'subscription_status');

            return [
                'institutions' => Institution::query()->count(),
                'active' => (int) (($byStatus['active'] ?? 0) + ($byStatus['expiring'] ?? 0)),
                'trial' => (int) ($byStatus['trial'] ?? 0),
                'expiring' => (int) ($byStatus['expiring'] ?? 0),
                'expired' => (int) (($byStatus['grace'] ?? 0) + ($byStatus['locked'] ?? 0)),
                'suspended' => Institution::query()->where('status', 'suspended')->count(),
                'pending_applications' => InstitutionApplication::query()->where('status', 'pending')->count(),
                'new_quotations' => QuotationRequest::query()->where('status', 'new')->count(),
                'pending_payments' => SubscriptionPayment::query()->where('status', 'submitted')->count(),
                'users' => User::query()->whereNotNull('institution_id')->count(),
                'students' => Schema::hasTable('students') ? DB::table('students')->whereNull('deleted_at')->count() : null,
            ];
        });

        $start = now()->startOfMonth()->subMonths(5);
        $created = Institution::query()->where('created_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, count(*) as total")->groupBy('ym')->pluck('total', 'ym');
        $applied = InstitutionApplication::query()->where('created_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, count(*) as total")->groupBy('ym')->pluck('total', 'ym');

        $growth = collect(range(0, 5))->map(function (int $i) use ($start, $created, $applied) {
            $m = $start->addMonths($i)->format('Y-m');

            return ['month' => $start->addMonths($i)->format('M'), 'institutions' => (int) ($created[$m] ?? 0), 'applications' => (int) ($applied[$m] ?? 0)];
        });

        $byPlan = Plan::query()->withCount('institutions')->orderBy('sort_order')->get()
            ->map(fn (Plan $p) => ['plan' => $p->name, 'institutions' => $p->institutions_count]);

        $activity = AuditLog::query()->latest('id')->limit(8)->get();
        $names = User::query()->whereIn('id', $activity->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $schools = Institution::query()->whereIn('id', $activity->pluck('institution_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/dashboard', [
            'stats' => $stats,
            'growth' => $growth,
            'byPlan' => $byPlan,
            'pending' => InstitutionApplication::query()->where('status', 'pending')->latest()->limit(5)->get(['uuid', 'institution_name', 'city', 'created_at'])
                ->map(fn ($a) => [...$a->only(['uuid', 'institution_name', 'city']), 'created_at' => $a->created_at?->toIso8601String()]),
            'expiringSoon' => Institution::query()->where('status', 'active')->where(fn ($q) => $q->whereIn('subscription_status', ['expiring', 'grace'])->orWhere(fn ($t) => $t->where('subscription_status', 'trial')->where('subscription_ends_at', '<=', now()->addDays(3))))->orderBy('subscription_ends_at')->limit(5)->get(['id', 'name', 'subscription_status', 'subscription_ends_at'])
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'status' => $i->subscription_status, 'ends_at' => $i->subscription_ends_at?->toIso8601String()]),
            'activity' => $activity->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'description' => $log->description,
                'subject' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'user' => $names[$log->user_id] ?? null,
                'institution' => $schools[$log->institution_id] ?? null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
