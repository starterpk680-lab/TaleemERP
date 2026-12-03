<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SubscriptionLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseThreeInstitutionAndStudentTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_isolation_server_fee_calculation_sibling_linking_and_readonly_block(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $plan = SubscriptionPlan::create([
            'name' => 'Business',
            'slug' => 'business',
            'price_monthly_pkr' => 9000,
            'price_yearly_pkr' => 90000,
            'max_students' => 1000,
            'max_staff' => 120,
            'max_branches' => 5,
        ]);

        $instA = Institution::create(['name' => 'School A', 'slug' => 'school-a', 'institution_type' => 'school', 'email' => 'a@pk.com', 'status' => 'active']);
        $instB = Institution::create(['name' => 'School B', 'slug' => 'school-b', 'institution_type' => 'academy', 'email' => 'b@pk.com', 'status' => 'active']);

        $branchA = Branch::create(['institution_id' => $instA->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        Branch::create(['institution_id' => $instB->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);

        $lifecycle = app(SubscriptionLifecycleService::class);
        $subA = $lifecycle->activateTrial($instA, $plan->id);
        $lifecycle->activateTrial($instB, $plan->id);

        $ownerA = User::create([
            'institution_id' => $instA->id,
            'default_branch_id' => $branchA->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner A',
            'email' => 'ownera@pk.com',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        // Cross-tenant access must be blocked (403)
        $this->actingAs($ownerA, 'sanctum')
            ->getJson('/api/v1/app/school-b/dashboard')
            ->assertStatus(403);

        // Register Student 1 with server-side fee calculation
        $res1 = $this->actingAs($ownerA, 'sanctum')
            ->postJson('/api/v1/app/school-a/students', [
                'full_name' => 'Zainab Ali',
                'gender' => 'female',
                'parent' => ['father_name' => 'Ali Raza', 'father_phone' => '03001234567'],
                'fee' => [
                    'admission_fee' => 5000,
                    'monthly_fee' => 4000,
                    'transport_fee' => 1000,
                    'discount_type' => 'percent',
                    'discount_value' => 10,
                    'scholarship_amount' => 500,
                    'effective_date' => '2026-12-03',
                ],
            ]);

        $res1->assertStatus(201);
        // Monthly gross = 4000+1000 = 5000; 10% = 500; scholarship = 500 -> monthly = 4000; initial = 5000+4000 = 9000
        $this->assertEquals(4000, (float) $res1->json('data.current_fee_agreement.computed_monthly_total'));
        $this->assertEquals(9000, (float) $res1->json('data.current_fee_agreement.computed_initial_total'));

        $parentId = $res1->json('data.parents.0.id');

        // Register Sibling linked to same parent with different fee
        $res2 = $this->actingAs($ownerA, 'sanctum')
            ->postJson('/api/v1/app/school-a/students', [
                'full_name' => 'Hamza Ali',
                'gender' => 'male',
                'existing_parent_id' => $parentId,
                'fee' => [
                    'admission_fee' => 0,
                    'monthly_fee' => 3500,
                    'discount_type' => 'fixed',
                    'discount_value' => 0,
                    'scholarship_amount' => 0,
                    'effective_date' => '2026-12-03',
                ],
            ]);
        $res2->assertStatus(201);

        // Read-only enforcement after 7d trial + 3d grace
        Carbon::setTestNow($subA->grace_ends_at->copy()->addHour());
        $this->actingAs($ownerA, 'sanctum')
            ->postJson('/api/v1/app/school-a/branches', ['name' => 'North Campus'])
            ->assertStatus(403)
            ->assertJson(['code' => 'SUBSCRIPTION_READ_ONLY']);
        Carbon::setTestNow();
    }
}
