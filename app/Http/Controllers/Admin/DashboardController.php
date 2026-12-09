<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // Cached briefly so dashboard visits never run heavy queries repeatedly.
        $stats = Cache::remember('admin.dashboard.stats', 60, function () {
            $byStatus = Institution::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

            return [
                'institutions' => (int) $byStatus->sum(),
                'active' => (int) ($byStatus['active'] ?? 0),
                'suspended' => (int) ($byStatus['suspended'] ?? 0),
                'users' => User::query()->whereNotNull('institution_id')->count(),
            ];
        });

        $start = now()->startOfMonth()->subMonths(5);
        $created = Institution::query()
            ->where('created_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, count(*) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym');

        $growth = collect(range(0, 5))->map(function (int $i) use ($start, $created) {
            $month = $start->addMonths($i);

            return ['month' => $month->format('M'), 'institutions' => (int) ($created[$month->format('Y-m')] ?? 0)];
        });

        $activity = AuditLog::query()->latest('id')->limit(8)->get();
        $names = User::query()->whereIn('id', $activity->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $schools = Institution::query()->whereIn('id', $activity->pluck('institution_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/dashboard', [
            'stats' => $stats,
            'growth' => $growth,
            'recentInstitutions' => Institution::query()->latest()->limit(5)->get(['id', 'name', 'slug', 'type', 'city', 'status', 'created_at'])
                ->map(fn (Institution $i) => [
                    'id' => $i->id, 'name' => $i->name, 'slug' => $i->slug, 'type' => $i->type,
                    'city' => $i->city, 'status' => $i->status, 'created_at' => $i->created_at?->toIso8601String(),
                ]),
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
