<?php

namespace App\Core\Tenancy\Middleware;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Institution;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves /app/{institution}/... to an institution and pins the tenant
 * context. The slug only LOCATES the institution: authority always comes from
 * the signed-in user's own institution_id. A mismatch is a 404 so we never
 * confirm that another school exists.
 */
class ResolveTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $slug = $route?->parameter('institution');

        if ($slug instanceof Institution) {
            $institution = $slug;
        } else {
            $institution = is_string($slug)
                ? Institution::query()->where('slug', $slug)->first()
                : null;
        }

        abort_if($institution === null || $institution->trashed(), 404);

        // Closed by the platform (waiting for deletion): nobody gets in, the login page included.
        if ($institution->isClosed()) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(410, 'This school\'s account is closed.');
            }

            return Inertia::render('tenant/suspended', ['reason' => null, 'status' => 'closed'])->toResponse($request)->setStatusCode(410);
        }

        $user = $request->user();

        if ($user !== null && (int) $user->institution_id !== (int) $institution->getKey()) {
            abort(404);
        }

        $this->context->set($institution);

        // Controllers never receive the slug; URLs are generated with it by default.
        $route->forgetParameter('institution');
        URL::defaults(['institution' => $institution->slug]);

        Inertia::share('tenant', fn () => [
            'id' => $institution->getKey(),
            'slug' => $institution->slug,
            'name' => $institution->name,
            'type' => $institution->type,
            'logo_url' => $institution->logoUrl(),
            'status' => $institution->status,
            'modules' => $institution->enabledModules(),
            // daily | period | both (Settings → Attendance)
            'attendance_mode' => app(InstitutionSettings::class)->get($institution, 'attendance.mode', 'daily'),
            // Parent ↔ teacher chat switched on (Settings → Chat)
            'chat' => (bool) app(InstitutionSettings::class)->get($institution, 'chat.enabled', false),
        ]);

        return $next($request);
    }
}
