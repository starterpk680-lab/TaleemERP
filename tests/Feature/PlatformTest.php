<?php

namespace Tests\Feature;

use App\Core\Appearance\AppearanceService;
use App\Core\Numbering\SequenceGenerator;
use App\Core\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    public function test_admin_dashboard_shows_real_counts(): void
    {
        $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $b->forceFill(['status' => Institution::STATUS_SUSPENDED])->save();

        $this->actingAs($this->superAdmin())->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->where('stats.institutions', 2)
            ->where('stats.trial', 1)
            ->where('stats.active', 0)
            ->where('stats.suspended', 1)
            ->has('growth', 6)
            ->has('byPlan')
            ->has('pending', 0));
    }

    public function test_tenant_dashboard_shows_only_own_counts(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $this->makeStaff($a);
        $this->makeStaff($b);
        $this->makeStaff($b);

        $this->actingAs($owner)->get("/app/{$a->slug}/dashboard")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('tenant/dashboard')
            ->where('stats.team', 2)
            ->where('stats.branches', 1)
            ->where('tenant.slug', $a->slug));
    }

    public function test_suspended_institution_is_blocked_but_data_kept(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');
        $a->forceFill(['status' => Institution::STATUS_SUSPENDED, 'suspended_reason' => 'Unpaid'])->save();

        // The owner can renew, so they are sent to the billing page…
        $this->actingAs($owner)->get("/app/{$a->slug}/dashboard")->assertRedirect("/app/{$a->slug}/billing");
        $this->actingAs($owner)->get("/app/{$a->slug}/billing")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/billing')->where('subscription.status', 'suspended')->where('subscription.suspended_reason', 'Unpaid'));

        // …while staff without billing access see the paused screen.
        $teacher = $this->makeStaff($a, 'teacher');
        $this->actingAs($teacher)->get("/app/{$a->slug}/dashboard")->assertStatus(423)
            ->assertInertia(fn (Assert $page) => $page->component('tenant/suspended')->where('reason', 'Unpaid'));

        $this->assertNotNull(Institution::query()->find($a->id));
    }

    public function test_sequences_are_sequential_and_per_institution(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $gen = app(SequenceGenerator::class);

        $this->assertSame('RCP-00001', $gen->next('receipt', $a->id, 'RCP-'));
        $this->assertSame('RCP-00002', $gen->next('receipt', $a->id, 'RCP-'));
        $this->assertSame('RCP-00001', $gen->next('receipt', $b->id, 'RCP-'));
    }

    public function test_model_changes_are_audited_without_secrets(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');

        $owner->update(['name' => 'Renamed Owner', 'password' => 'AnotherSecret1']);

        $log = AuditLog::query()->where('auditable_type', $owner->getMorphClass())->where('auditable_id', $owner->id)->where('action', 'updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('Renamed Owner', $log->new_values['name']);
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertSame($a->id, $log->institution_id);
    }

    public function test_audit_logs_cannot_be_changed_or_deleted(): void
    {
        $this->makeInstitution('School A');
        $log = AuditLog::query()->first();

        $log->action = 'tampered';
        $this->assertFalse($log->save());
        $this->assertFalse($log->delete());
        $this->assertNotSame('tampered', AuditLog::query()->find($log->id)->action);
    }

    public function test_design_tokens_are_injected_and_saved_versions_apply(): void
    {
        app(AppearanceService::class)->save(['light' => ['primary' => '#1d4ed8']], null);

        $this->get('/login')->assertOk()->assertSee('--primary:#1d4ed8;', false);
    }

    public function test_provisioning_creates_main_branch_roles_and_owner(): void
    {
        [$a, $owner] = $this->makeInstitution('School A');

        $this->assertTrue($owner->is_owner);
        $this->assertSame($a->id, $owner->institution_id);
        $this->assertSame($owner->id, $a->fresh()->owner_user_id);
        $this->assertSame('+923001234567', $a->phone);
        $this->assertSame('MAIN', app(TenantContext::class)->runAs($a, fn () => Branch::query()->value('code')));
    }

    public function test_account_profile_update_normalizes_phone(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        $this->actingAs($owner)->put('/account/profile', ['name' => 'Ayesha', 'email' => $owner->email, 'phone' => '0333 4445566'])->assertSessionHasNoErrors();
        $this->assertSame('+923334445566', $owner->fresh()->phone);

        $this->actingAs($owner)->put('/account/profile', ['name' => 'Ayesha', 'email' => $owner->email, 'phone' => '12345'])->assertSessionHasErrors('phone');
    }

    public function test_home_and_health_pages_respond(): void
    {
        $this->get('/')->assertOk()->assertSee('TaleemERP');
        $this->get('/up')->assertOk();
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/login')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_unknown_pages_render_the_friendly_error_page(): void
    {
        $this->get('/this-does-not-exist')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
    }

    public function test_create_super_admin_command(): void
    {
        $this->artisan('taleem:create-super-admin', ['email' => 'Boss@Example.com'])
            ->expectsQuestion('Password (min 8 characters)', 'verysecret1')
            ->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'boss@example.com')->first()->isSuperAdmin());
    }
}
