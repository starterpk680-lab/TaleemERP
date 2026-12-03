<?php

namespace Tests\Feature;

use App\Models\InstitutionApplication;
use App\Models\Role;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseTwoSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_super_admin_cannot_access_super_admin_routes(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $user = User::create([
            'role_id' => $ownerRole->id,
            'name' => 'Regular Owner',
            'email' => 'owner@test.pk',
            'password' => Hash::make('Password@123'),
            'is_super_admin' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/super-admin/dashboard')
            ->assertStatus(403);
    }

    public function test_application_approval_activates_seven_day_trial_and_prevents_duplicate_payment_approval(): void
    {
        $superRole = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
        Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);

        $superAdmin = User::create([
            'role_id' => $superRole->id,
            'name' => 'Super Admin',
            'email' => 'super@trafiloop.org',
            'password' => Hash::make('Admin@12345'),
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $plan = SubscriptionPlan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price_monthly_pkr' => 2500,
            'price_yearly_pkr' => 25000,
            'max_students' => 150,
            'max_staff' => 20,
            'max_branches' => 1,
        ]);

        $app = InstitutionApplication::create([
            'institution_name' => 'Apex Science Academy',
            'slug' => 'apex-science-academy',
            'institution_type' => 'academy',
            'owner_name' => 'Bilal Raza',
            'email' => 'bilal@apex.pk',
            'phone' => '03001112233',
            'requested_plan_id' => $plan->id,
            'status' => 'pending',
        ]);

        $approveRes = $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v1/super-admin/applications/{$app->id}/approve");

        $approveRes->assertStatus(200);
        $this->assertDatabaseHas('institutions', ['slug' => 'apex-science-academy']);
        $this->assertDatabaseHas('subscriptions', ['status' => 'trial']);

        $subscriptionId = $approveRes->json('data.subscription.id');
        $institutionId = $approveRes->json('data.institution.id');

        $payment = SubscriptionPayment::create([
            'institution_id' => $institutionId,
            'subscription_id' => $subscriptionId,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'amount' => 2500,
            'currency' => 'PKR',
            'payment_method' => 'easypaisa',
            'transaction_ref' => 'EP-11223344',
            'status' => 'pending',
        ]);

        // First approval succeeds
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v1/super-admin/payments/{$payment->id}/approve")
            ->assertStatus(200);

        // Second approval on same payment is blocked (duplicate prevention)
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v1/super-admin/payments/{$payment->id}/approve")
            ->assertStatus(422);
    }
}
