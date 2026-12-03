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

class PhaseSevenPortalAndTimetableTest extends TestCase
{
    use RefreshDatabase;

    public function test_timetable_prevents_teacher_conflict_on_same_day_and_period(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $plan = SubscriptionPlan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price_monthly_pkr' => 2500,
            'price_yearly_pkr' => 25000,
            'max_students' => 150,
            'max_staff' => 20,
            'max_branches' => 1,
        ]);

        $inst = Institution::create(['name' => 'TT School', 'slug' => 'tt-school', 'institution_type' => 'school', 'email' => 'tt@pk.com', 'status' => 'active']);
        $branch = Branch::create(['institution_id' => $inst->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        app(SubscriptionLifecycleService::class)->activateTrial($inst, $plan->id);

        $owner = User::create([
            'institution_id' => $inst->id,
            'default_branch_id' => $branch->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner',
            'email' => 'owner@tt.pk',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/tt-school/timetable', [
            'class_or_batch' => 'Class 9-A',
            'subject_name' => 'Physics',
            'teacher_name' => 'Prof. Kamran',
            'day_of_week' => 'monday',
            'period_number' => 1,
            'start_time' => '08:00',
            'end_time' => '08:45',
            'room' => 'Room 101',
        ])->assertStatus(201);

        // Same teacher, same day, same period in another class -> 422 conflict
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/tt-school/timetable', [
            'class_or_batch' => 'Class 10-A',
            'subject_name' => 'Physics',
            'teacher_name' => 'Prof. Kamran',
            'day_of_week' => 'monday',
            'period_number' => 1,
            'start_time' => '08:00',
            'end_time' => '08:45',
            'room' => 'Room 102',
        ])->assertStatus(422);
    }
}
