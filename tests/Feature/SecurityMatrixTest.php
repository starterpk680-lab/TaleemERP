<?php

namespace Tests\Feature;

use App\Core\Auth\AccountLock;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/** Route-level security audit: every tenant/admin route is guarded, and users without permissions are refused everywhere. */
class SecurityMatrixTest extends TestCase
{
    /** Tenant routes that deliberately need only a signed-in user (or none). */
    private const OPEN = ['tenant.home', 'tenant.login', 'tenant.login.store', 'tenant.login.from-app', 'tenant.notifications', 'tenant.notifications.read'];

    /** @return list<Route> */
    private function routes(string $prefix): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), fn (Route $r) => str_starts_with((string) $r->getName(), $prefix)));
    }

    public function test_every_tenant_route_requires_auth_and_a_permission(): void
    {
        foreach ($this->routes('tenant.') as $r) {
            $mw = $r->gatherMiddleware();
            if (! in_array($r->getName(), ['tenant.login', 'tenant.login.store', 'tenant.login.from-app'], true)) {
                $this->assertContains('auth', $mw, "{$r->getName()} must require sign-in");
                $this->assertContains('subscription', $mw, "{$r->getName()} must pass the subscription gate");
            }
            if (! in_array($r->getName(), self::OPEN, true)) {
                $this->assertNotEmpty(array_filter($mw, fn ($m) => is_string($m) && str_starts_with($m, 'permission:')), "{$r->getName()} has no permission check");
            }
            $this->assertContains('tenant', $mw, "{$r->getName()} must resolve the tenant");
        }
    }

    public function test_every_admin_route_requires_platform_admin(): void
    {
        $routes = $this->routes('admin.');
        $this->assertNotEmpty($routes);
        foreach ($routes as $r) {
            $mw = $r->gatherMiddleware();
            $this->assertContains('platform', $mw, "{$r->getName()} must be platform-only");
            $this->assertContains('auth', $mw);
        }
    }

    public function test_user_without_permissions_and_portal_users_are_refused_on_every_staff_page(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $nobody = $this->makeStaff($school, null, ['user_type' => User::TYPE_STAFF]);
        $parent = $this->makeStaff($school, null, ['user_type' => User::TYPE_PARENT]);
        $checked = 0;
        foreach ($this->routes('tenant.') as $r) {
            if (! in_array('GET', $r->methods(), true) || in_array($r->getName(), self::OPEN, true) || str_starts_with((string) $r->getName(), 'tenant.portal')) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[a-z_]+\??\}/', '1', str_replace('{institution}', 'al-noor', $r->uri()));
            foreach ([$nobody, $parent] as $u) {
                $status = $this->actingAs($u)->get($uri)->getStatusCode();
                $this->assertContains($status, [403, 404], "{$u->user_type} got {$status} on {$uri}");
            }
            $checked++;
        }
        $this->assertGreaterThan(60, $checked);
        // The owner of another school is refused too.
        [, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner)->get('/app/al-noor/dashboard')->assertNotFound();
        $this->assertNotNull($owner);
    }

    public function test_security_headers(): void
    {
        $res = $this->get('/');
        $res->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $res->headers->get('Content-Security-Policy'));
    }

    public function test_login_is_rate_limited(): void
    {
        [$school] = $this->makeInstitution('Al-Noor School', 'al-noor');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/app/al-noor/login', ['login' => 'someone@x.test', 'password' => 'wrong']);
        }
        // An unknown login gets the same "locked" answer as a real one, so nothing is revealed.
        $this->post('/app/al-noor/login', ['login' => 'someone@x.test', 'password' => 'wrong'])->assertSessionHasErrors(['login' => AccountLock::message()]);
        $this->assertNotNull($school);
    }
}
