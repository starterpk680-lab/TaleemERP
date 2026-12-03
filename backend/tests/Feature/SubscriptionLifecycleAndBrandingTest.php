<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPayment;
use App\Services\BrandingService;
use App\Services\SubscriptionLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionLifecycleAndBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_seven_day_trial_grace_period_readonly_and_renewal(): void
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

        $institution = Institution::create([
            'name' => 'Al-Noor Academy',
            'slug' => 'al-noor-academy',
            'institution_type' => 'academy',
            'email' => 'info@alnoor.pk',
            'currency' => 'PKR',
            'status' => 'active',
        ]);

        $service = app(SubscriptionLifecycleService::class);
        $subscription = $service->activateTrial($institution, $plan->id);

        $this->assertEquals('trial', $subscription->status);
        $this->assertEquals(7, (int) $subscription->trial_starts_at->diffInDays($subscription->trial_ends_at));

        // Simulate day 8 (inside 3-day grace period)
        Carbon::setTestNow($subscription->trial_ends_at->copy()->addDay());
        $subscription = $service->syncStatus($subscription);
        $this->assertEquals('grace_period', $subscription->status);

        // Simulate day 11 (past 3-day grace period -> read_only)
        Carbon::setTestNow($subscription->grace_ends_at->copy()->addHour());
        $subscription = $service->syncStatus($subscription);
        $this->assertEquals('read_only', $subscription->status);

        // Manual payment verification restores active access
        $payment = SubscriptionPayment::create([
            'institution_id' => $institution->id,
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'amount' => 2500,
            'currency' => 'PKR',
            'payment_method' => 'jazzcash',
            'transaction_ref' => 'JC-99887766',
            'status' => 'pending',
        ]);

        $renewed = $service->approvePaymentAndRenew($payment, 1);
        $this->assertEquals('active', $renewed->status);
        Carbon::setTestNow();
    }

    public function test_branding_logo_update_increments_cache_buster_version(): void
    {
        $service = app(BrandingService::class);
        $first = $service->updateBranding([
            'platform_name' => 'TaleemERP',
            'logo_path' => 'branding/logo-v1.png',
        ]);

        $second = $service->updateBranding([
            'logo_path' => 'branding/logo-v2.png',
        ]);

        $this->assertGreaterThan($first['logo_version'], $second['logo_version']);
        $this->assertStringContainsString('?v='.$second['logo_version'], $second['logo_url']);
    }
}
