<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Employee;
use App\Models\InstitutionApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Modules\Hr\SalaryService;
use Database\Seeders\PlansSeeder;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Fixes from the first round of owner testing (Dec 2026). */
class FeedbackRoundTest extends TestCase
{
    public function test_trial_starts_at_the_owners_first_sign_in_not_at_approval(): void
    {
        [$school, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $trial = Subscription::query()->where('institution_id', $school->id)->sole();
        $this->assertSame(Subscription::TRIAL, $trial->type);
        // Approved 5 days ago; owner never signed in.
        $trial->forceFill(['starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(2)])->save();
        $owner->forceFill(['last_login_at' => null])->save();

        $this->post('/app/noor/login', ['login' => $owner->email, 'password' => 'password'])->assertRedirect();
        $trial->refresh();
        $this->assertTrue($trial->starts_at->isToday());
        $this->assertEqualsWithDelta(7, $trial->starts_at->diffInDays($trial->ends_at), 0.01);

        // A second sign-in changes nothing.
        $this->post('/logout');
        $before = $trial->ends_at;
        $this->travel(1)->days();
        $this->post('/app/noor/login', ['login' => $owner->email, 'password' => 'password']);
        $this->assertEquals($before, $trial->fresh()->ends_at);
    }

    public function test_super_admin_viewing_as_owner_does_not_start_the_trial(): void
    {
        [$school, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $trial = Subscription::query()->where('institution_id', $school->id)->sole();
        $trial->forceFill(['starts_at' => now()->subDays(3), 'ends_at' => now()->addDays(4)])->save();
        $owner->forceFill(['last_login_at' => null])->save();

        $this->actingAs($this->superAdmin())->post("/admin/institutions/{$school->id}/impersonate")->assertRedirect();
        $this->assertNull($owner->fresh()->last_login_at);
        $this->assertFalse($trial->fresh()->starts_at->isToday());
    }

    public function test_application_reference_is_short_and_searchable(): void
    {
        $app = InstitutionApplication::query()->forceCreate([
            'uuid' => (string) str()->ulid(), 'institution_name' => 'Iqra School', 'institution_type' => 'school', 'desired_slug' => 'iqra',
            'contact_person' => 'Ali', 'email' => 'ali@iqra.test', 'phone' => '+923001234567', 'phone_raw' => '03001234567', 'city' => 'Lahore', 'status' => 'pending',
        ]);
        $ref = $app->reference();
        $this->assertMatchesRegularExpression('/^TE-[0-9A-Z]{8}$/', $ref);
        $this->actingAs($this->superAdmin())->get('/admin/applications?search='.$ref)
            ->assertInertia(fn (Assert $p) => $p->where('items.data.0.reference', $ref)->count('items.data', 1));
    }

    public function test_signed_in_pages_are_not_cached_and_report_timing(): void
    {
        [, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $res = $this->actingAs($owner)->get('/app/noor/dashboard')->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('app;dur=', (string) $res->headers->get('Server-Timing'));
    }

    public function test_slow_requests_are_listed_on_system_status(): void
    {
        Cache::forever('perf:slow', [['at' => now()->toIso8601String(), 'method' => 'POST', 'path' => '/login', 'status' => 302, 'ms' => 9000, 'db_ms' => 8500, 'queries' => 4]]);
        $this->actingAs($this->superAdmin())->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('slow.0.path', '/login'));
    }

    public function test_locked_feature_notice_on_subscription_page(): void
    {
        $this->seed(PlansSeeder::class);
        [$school, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $school->forceFill(['plan_id' => Plan::query()->where('slug', 'starter')->value('id')])->save();
        $this->actingAs($owner)->get('/app/noor/billing?feature=exams')
            ->assertInertia(fn (Assert $p) => $p->where('feature.name', 'Examinations')->where('feature.plans', ['Growth', 'Network']));
        $this->actingAs($owner)->get('/app/noor/billing?feature=fees')->assertInertia(fn (Assert $p) => $p->where('feature', null));
    }

    public function test_staff_can_be_added_with_a_joining_salary(): void
    {
        $this->seed(PlansSeeder::class);
        [$school, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $school->forceFill(['plan_id' => Plan::query()->where('slug', 'growth')->value('id')])->save();
        $this->actingAs($owner)->post('/app/noor/staff', ['name' => 'Sana Iqbal', 'employment_type' => 'permanent', 'status' => 'active', 'is_teacher' => true, 'joining_date' => '2026-12-01', 'monthly_salary' => 42000])
            ->assertSessionHasNoErrors();
        $employee = app(TenantContext::class)->runAs($school, fn () => Employee::query()->withoutGlobalScope('branch')->where('name', 'Sana Iqbal')->sole());
        $structure = app(TenantContext::class)->runAs($school, fn () => app(SalaryService::class)->structure($employee));
        $this->assertEquals(42000, $structure['basic'] ?? $structure['basic_salary'] ?? null);
    }

    public function test_profile_corner_shows_the_users_own_role(): void
    {
        [$school, $owner] = $this->makeInstitution('Noor Academy', 'noor');
        $teacher = $this->makeStaff($school, 'teacher');
        $this->actingAs($owner)->get('/app/noor/dashboard')->assertInertia(fn (Assert $p) => $p->where('auth.user.role_label', 'Owner / Admin'));
        $this->actingAs($teacher)->get('/app/noor/dashboard')->assertInertia(fn (Assert $p) => $p->where('auth.user.role_label', 'Teacher'));
    }
}
