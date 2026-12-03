<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseEightExtendedOpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_extended_operations_library_inventory_transport_and_reports(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $plan = SubscriptionPlan::create([
            'name' => 'Enterprise',
            'slug' => 'enterprise',
            'price_monthly_pkr' => 15000,
            'price_yearly_pkr' => 150000,
            'max_students' => 5000,
            'max_staff' => 500,
            'max_branches' => 20,
        ]);

        $inst = Institution::create(['name' => 'Ops School', 'slug' => 'ops-school', 'institution_type' => 'school', 'email' => 'ops@pk.com', 'status' => 'active']);
        $branch = Branch::create(['institution_id' => $inst->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        app(SubscriptionLifecycleService::class)->activateTrial($inst, $plan->id);

        $owner = User::create([
            'institution_id' => $inst->id,
            'default_branch_id' => $branch->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner',
            'email' => 'owner@ops.pk',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/ops-school/operations/books', [
            'title' => 'FSC Physics Part 1',
            'author' => 'PTB',
            'total_copies' => 25,
        ])->assertStatus(201);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/ops-school/operations/inventory', [
            'name' => 'Whiteboard Markers',
            'category' => 'Stationery',
            'quantity' => 100,
        ])->assertStatus(201);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/ops-school/operations/transport', [
            'route_name' => 'Gulberg to Johar Town',
            'vehicle_no' => 'LEA-2026',
            'driver_name' => 'Aslam',
            'driver_phone' => '03001234567',
            'monthly_fee_pkr' => 2500,
        ])->assertStatus(201);

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/app/ops-school/reports/summary')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['students_total', 'employees_total', 'fees_collected_pkr']]);
    }
}
