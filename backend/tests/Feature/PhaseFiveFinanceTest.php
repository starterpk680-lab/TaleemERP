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

class PhaseFiveFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_fee_generation_partial_payment_immutable_ledger_and_payroll_snapshot(): void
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

        $inst = Institution::create(['name' => 'Finance School', 'slug' => 'finance-school', 'institution_type' => 'school', 'email' => 'fin@pk.com', 'status' => 'active']);
        $branch = Branch::create(['institution_id' => $inst->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        app(SubscriptionLifecycleService::class)->activateTrial($inst, $plan->id);

        $owner = User::create([
            'institution_id' => $inst->id,
            'default_branch_id' => $branch->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner',
            'email' => 'owner@fin.pk',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        // Enroll student with 5000 PKR/mo fee
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/finance-school/students', [
            'full_name' => 'Student One',
            'gender' => 'male',
            'parent' => ['father_name' => 'Father One', 'father_phone' => '03001112233'],
            'fee' => ['monthly_fee' => 5000, 'effective_date' => '2026-12-01'],
        ])->assertStatus(201);

        // Generate monthly invoices
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/finance-school/fees/generate-monthly', [
            'billing_month' => '2026-12',
        ])->assertStatus(201)->assertJson(['created_count' => 1]);

        $invoices = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/app/finance-school/fees/invoices');
        $invoiceId = $invoices->json('data.0.id');

        // Partial payment (2000 out of 5000)
        $collect = $this->actingAs($owner, 'sanctum')->postJson("/api/v1/app/finance-school/fees/invoices/{$invoiceId}/collect", [
            'amount' => 2000,
            'payment_method' => 'jazzcash',
            'reference_no' => 'JC-112233',
        ]);
        $collect->assertStatus(201);
        $this->assertEquals('partial', $collect->json('data.invoice.status'));
        $this->assertEquals(3000, (float) $collect->json('data.invoice.balance_due'));

        // Ledger has 1 debit (5000) + 1 credit (2000)
        $ledger = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/app/finance-school/fees/ledger');
        $this->assertCount(2, $ledger->json('data'));

        // Onboard employee & generate payroll snapshot
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/finance-school/employees', [
            'category' => 'teaching',
            'full_name' => 'Teacher One',
            'gender' => 'female',
            'phone' => '03009998877',
            'designation' => 'Math Teacher',
            'employment_type' => 'permanent',
            'joining_date' => '2026-11-01',
            'salary' => ['basic_salary' => 40000, 'effective_from' => '2026-11-01'],
        ])->assertStatus(201);

        $payroll = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/finance-school/payrolls/generate', [
            'payroll_month' => '2026-12',
        ]);
        $payroll->assertStatus(201);
        $this->assertEquals(40000, (float) $payroll->json('data.total_net_pkr'));
    }
}
