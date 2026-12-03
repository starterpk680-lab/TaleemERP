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

class PhaseFourStaffAndAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_registration_salary_revision_preserves_history_and_attendance(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $plan = SubscriptionPlan::create([
            'name' => 'Professional',
            'slug' => 'professional',
            'price_monthly_pkr' => 5000,
            'price_yearly_pkr' => 50000,
            'max_students' => 400,
            'max_staff' => 50,
            'max_branches' => 2,
        ]);

        $inst = Institution::create(['name' => 'Model Academy', 'slug' => 'model-academy', 'institution_type' => 'academy', 'email' => 'm@pk.com', 'status' => 'active']);
        $branch = Branch::create(['institution_id' => $inst->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        app(SubscriptionLifecycleService::class)->activateTrial($inst, $plan->id);

        $owner = User::create([
            'institution_id' => $inst->id,
            'default_branch_id' => $branch->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner',
            'email' => 'owner@model.pk',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        $res = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/model-academy/employees', [
            'category' => 'teaching',
            'full_name' => 'Prof. Kamran',
            'gender' => 'male',
            'phone' => '03001112233',
            'designation' => 'Physics Lecturer',
            'employment_type' => 'permanent',
            'joining_date' => '2026-12-01',
            'salary' => [
                'basic_salary' => 50000,
                'house_allowance' => 10000,
                'tax_deduction' => 2000,
                'effective_from' => '2026-12-01',
            ],
        ]);

        $res->assertStatus(201);
        $this->assertEquals(60000, (float) $res->json('data.current_salary.gross_salary'));
        $this->assertEquals(58000, (float) $res->json('data.current_salary.net_salary'));

        $empId = $res->json('data.id');

        // Salary revision creates a new record without deleting old one
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/app/model-academy/employees/{$empId}/salary-revisions", [
            'basic_salary' => 60000,
            'house_allowance' => 10000,
            'tax_deduction' => 2500,
            'effective_from' => '2027-01-01',
            'revision_reason' => 'Annual Increment',
        ])->assertStatus(201);

        $profile = $this->actingAs($owner, 'sanctum')->getJson("/api/v1/app/model-academy/employees/{$empId}");
        $this->assertCount(2, $profile->json('data.salary_structures'));

        // Mark bulk attendance
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/model-academy/attendance/bulk', [
            'attendee_type' => 'employee',
            'attendance_date' => '2026-12-03',
            'entries' => [['attendee_id' => $empId, 'status' => 'present']],
        ])->assertStatus(200);
    }
}
