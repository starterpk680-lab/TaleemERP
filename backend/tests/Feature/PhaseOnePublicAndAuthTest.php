<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\OtpCode;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseOnePublicAndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_application_remains_pending_and_prevents_duplicate_slug(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price_monthly_pkr' => 2500,
            'price_yearly_pkr' => 25000,
            'max_students' => 150,
            'max_staff' => 20,
            'max_branches' => 1,
        ]);

        $response = $this->postJson('/api/v1/public/applications', [
            'institution_name' => 'Bright Future Academy',
            'slug' => 'bright-future-academy',
            'institution_type' => 'academy',
            'owner_name' => 'Usman Tariq',
            'email' => 'usman@brightfuture.pk',
            'phone' => '03001234567',
            'city' => 'Lahore',
            'estimated_students' => 120,
            'requested_plan_id' => $plan->id,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('institution_applications', [
            'slug' => 'bright-future-academy',
            'status' => 'pending',
        ]);
        // Trial must NOT be activated before Super Admin approval
        $this->assertEquals(0, Institution::count());

        // Duplicate slug must be rejected
        $duplicate = $this->postJson('/api/v1/public/applications', [
            'institution_name' => 'Another Academy',
            'slug' => 'bright-future-academy',
            'institution_type' => 'academy',
            'owner_name' => 'Ali Khan',
            'email' => 'ali@example.com',
            'phone' => '03009998877',
        ]);

        $duplicate->assertStatus(422);
    }

    public function test_login_otp_verification_and_password_reset_flow(): void
    {
        $role = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $user = User::create([
            'role_id' => $role->id,
            'name' => 'Test Owner',
            'username' => 'testowner',
            'email' => 'owner@school.pk',
            'password' => Hash::make('OldPass@123'),
            'is_active' => true,
        ]);

        // Login succeeds
        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'owner@school.pk',
            'password' => 'OldPass@123',
        ]);
        $login->assertStatus(200)->assertJsonStructure(['data' => ['token', 'user']]);

        // OTP verification & password reset
        OtpCode::create([
            'email' => 'owner@school.pk',
            'code' => '135622',
            'purpose' => 'password_reset',
            'expires_at' => Carbon::now()->addMinutes(10),
        ]);

        $this->postJson('/api/v1/auth/verify-otp', [
            'email' => 'owner@school.pk',
            'code' => '135622',
        ])->assertStatus(200)->assertJson(['verified' => true]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'owner@school.pk',
            'code' => '135622',
            'password' => 'NewSecure@123',
            'password_confirmation' => 'NewSecure@123',
        ])->assertStatus(200);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'testowner',
            'password' => 'NewSecure@123',
        ])->assertStatus(200);
    }
}
