<?php

namespace Tests\Feature;

use App\Core\Tenancy\MissingTenantContext;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Models\Branch;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The most important guarantee of the platform: one school can never read or
 * change another school's data.
 */
class TenantIsolationTest extends TestCase
{
    public function test_tenant_models_return_nothing_without_a_tenant_context(): void
    {
        $this->makeInstitution('School A');
        app(TenantContext::class)->forget();

        $this->assertSame(0, Branch::query()->count(), 'Queries without a tenant must fail closed.');
    }

    public function test_tenant_scope_limits_rows_to_the_current_institution(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $ctx = app(TenantContext::class);

        $ctx->runAs($b, fn () => Branch::query()->create(['name' => 'B City', 'code' => 'BCITY']));

        $namesForA = $ctx->runAs($a, fn () => Branch::query()->pluck('name')->all());
        $this->assertSame(['Main Campus'], $namesForA);

        $this->assertSame(3, $ctx->bypass(fn () => Branch::query()->count()), 'Platform mode sees all tenants.');
    }

    public function test_creating_tenant_data_without_context_is_refused(): void
    {
        $this->makeInstitution('School A');
        app(TenantContext::class)->forget();

        $this->expectException(MissingTenantContext::class);
        Branch::query()->create(['name' => 'Orphan', 'code' => 'ORPH']);
    }

    public function test_a_record_cannot_be_created_for_another_institution(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');

        $this->expectException(MissingTenantContext::class);
        app(TenantContext::class)->runAs($a, function () use ($b) {
            $branch = new Branch(['name' => 'Sneaky', 'code' => 'SNK']);
            $branch->forceFill(['institution_id' => $b->id])->save();
        });
    }

    public function test_tenant_validation_rule_rejects_ids_from_other_schools(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $ctx = app(TenantContext::class);
        $branchOfB = $ctx->runAs($b, fn () => Branch::query()->first());

        $passes = $ctx->runAs($a, fn () => Validator::make(['branch_id' => $branchOfB->id], ['branch_id' => [TenantRules::exists('branches')]])->passes());

        $this->assertFalse($passes);
    }

    public function test_a_user_cannot_open_another_schools_workspace(): void
    {
        [$a, $ownerA] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');

        $this->actingAs($ownerA)->get("/app/{$a->slug}/dashboard")->assertOk();
        $this->actingAs($ownerA)->get("/app/{$b->slug}/dashboard")->assertNotFound();
        $this->actingAs($ownerA)->get("/app/{$b->slug}/login")->assertNotFound();
    }

    public function test_unknown_institution_slug_is_404(): void
    {
        $this->get('/app/does-not-exist/login')->assertNotFound();
    }

    public function test_branch_switch_cannot_select_another_schools_branch(): void
    {
        [$a, $ownerA] = $this->makeInstitution('School A');
        [$b] = $this->makeInstitution('School B');
        $branchOfB = app(TenantContext::class)->runAs($b, fn () => Branch::query()->first());

        $this->actingAs($ownerA)
            ->post("/app/{$a->slug}/branch", ['branch_id' => $branchOfB->id])
            ->assertNotFound();
    }

    public function test_super_admin_cannot_enter_tenant_routes_directly(): void
    {
        [$a] = $this->makeInstitution('School A');

        $this->actingAs($this->superAdmin())->get("/app/{$a->slug}/dashboard")->assertNotFound();
    }

    public function test_tenant_users_cannot_open_the_super_admin_area(): void
    {
        [, $owner] = $this->makeInstitution('School A');

        $this->actingAs($owner)->get('/admin')->assertNotFound();
    }
}
