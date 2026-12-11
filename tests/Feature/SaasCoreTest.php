<?php

namespace Tests\Feature;

use App\Core\Subscription\SubscriptionService;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\ApplicationApproved;
use App\Notifications\ApplicationReceived;
use App\Notifications\NewApplicationAlert;
use App\Notifications\PaymentSubmitted;
use App\Notifications\SubscriptionNotice;
use Database\Seeders\PlansSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaasCoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(PlansSeeder::class);
    }

    private function applicationData(array $overrides = []): array
    {
        return [
            'institution_name' => 'Iqra Model School',
            'institution_type' => 'school',
            'desired_slug' => 'iqra-model',
            'contact_person' => 'Ayesha Khan',
            'phone' => '0300 1234567',
            'email' => 'Ayesha@Example.com',
            'city' => 'Lahore',
            'agree' => '1',
            ...$overrides,
        ];
    }

    private function approve(InstitutionApplication $app, User $admin, array $overrides = []): TestResponse
    {
        return $this->actingAs($admin)->post("/admin/applications/{$app->uuid}/approve", [
            'slug' => $app->desired_slug,
            'plan_id' => Plan::query()->where('slug', 'starter')->value('id'),
            'trial_days' => 7,
            'owner_name' => $app->contact_person,
            'owner_email' => $app->email,
            ...$overrides,
        ]);
    }

    // ── Registration ──────────────────────────────────────────────────

    public function test_registration_accepts_both_phone_formats_and_normalises(): void
    {
        $admin = $this->superAdmin();

        $this->post('/register', $this->applicationData())->assertRedirect('/register/done');
        $this->post('/register', $this->applicationData(['desired_slug' => 'iqra-two', 'phone' => '+92 321 7654321']))->assertRedirect('/register/done');

        $this->assertSame(['+923001234567', '+923217654321'], InstitutionApplication::query()->orderBy('id')->pluck('phone')->all());
        $this->assertSame('ayesha@example.com', InstitutionApplication::query()->first()->email);
        $this->assertSame(InstitutionApplication::PENDING, InstitutionApplication::query()->first()->status);
        $this->assertSame(0, Institution::query()->count(), 'No institution exists before approval');

        Notification::assertSentOnDemand(ApplicationReceived::class);
        Notification::assertSentTo($admin, NewApplicationAlert::class);
    }

    /** Phase 10: after registering, the school sees the waiting list; later it can check with number + email only. */
    public function test_waiting_list_after_registering_and_status_check(): void
    {
        $this->superAdmin();
        $this->post('/register', $this->applicationData(['desired_slug' => 'first-school', 'institution_name' => 'First School']));
        $this->post('/register', $this->applicationData())->assertRedirect('/register/done');
        $this->get('/register/done')->assertOk()->assertInertia(fn ($p) => $p->component('public/register-done')
            ->where('application.institution', 'Iqra Model School')->where('application.status', 'pending')->where('application.ahead', 1));
        $app = InstitutionApplication::query()->where('desired_slug', 'iqra-model')->sole();

        $this->get('/register/status')->assertOk()->assertInertia(fn ($p) => $p->component('public/register-status')->where('application', null));
        // The right number with someone else's email shows nothing.
        $this->post('/register/status', ['reference' => $app->reference(), 'email' => 'other@example.com'])->assertInertia(fn ($p) => $p->where('application', null)->where('notFound', true));
        $this->post('/register/status', ['reference' => strtolower($app->reference()), 'email' => 'AYESHA@example.com'])
            ->assertInertia(fn ($p) => $p->where('application.reference', $app->reference())->where('application.ahead', 1));
        $this->post('/register/status', ['reference' => 'TE-%', 'email' => 'ayesha@example.com'])->assertInertia(fn ($p) => $p->where('notFound', true));
        // Approved: no longer in the queue.
        $app->forceFill(['status' => InstitutionApplication::APPROVED])->save();
        $this->post('/register/status', ['reference' => $app->reference(), 'email' => 'ayesha@example.com'])->assertInertia(fn ($p) => $p->where('application.status', 'approved')->where('application.ahead', 0));
    }

    public function test_registration_rejects_bad_phone_missing_consent_and_taken_slug(): void
    {
        $this->post('/register', $this->applicationData(['phone' => '042 1234567', 'agree' => '']))
            ->assertSessionHasErrors(['phone', 'agree']);

        $this->makeInstitution('Taken', 'iqra-model');
        $this->post('/register', $this->applicationData())->assertSessionHasErrors('desired_slug');

        $this->getJson('/register/slug-check?slug=iqra-model')->assertJson(['valid' => true, 'available' => false]);
        $this->getJson('/register/slug-check?slug=Fresh School')->assertJson(['slug' => 'fresh-school', 'valid' => true, 'available' => true]);
        $this->assertSame(0, InstitutionApplication::query()->count());
    }

    public function test_quote_request_is_stored_without_prices(): void
    {
        $this->post('/request-quote', ['institution_name' => 'City Academy', 'contact_person' => 'Bilal', 'phone' => '03111234567'])->assertRedirect();
        $this->assertDatabaseHas('quotation_requests', ['institution_name' => 'City Academy', 'phone' => '+923111234567', 'status' => 'new', 'quoted_amount' => null]);
    }

    // ── Approval ──────────────────────────────────────────────────────

    public function test_approval_starts_trial_and_welcome_link_sets_password(): void
    {
        $admin = $this->superAdmin();
        $this->post('/register', $this->applicationData());
        $app = InstitutionApplication::query()->firstOrFail();

        $this->travelTo(now()->addDays(3)); // trial must start at approval, not at application
        $response = $this->approve($app, $admin);

        $institution = Institution::query()->where('slug', 'iqra-model')->firstOrFail();
        $response->assertRedirect("/admin/institutions/{$institution->id}");
        $url = session('set_password_url');
        $this->assertNotNull($url);

        $app->refresh();
        $this->assertSame(InstitutionApplication::APPROVED, $app->status);
        $this->assertSame($institution->id, $app->institution_id);

        $trial = Subscription::query()->where('institution_id', $institution->id)->sole();
        $this->assertSame(Subscription::TRIAL, $trial->type);
        $this->assertTrue($trial->starts_at->isSameMinute(now()));
        $this->assertTrue($trial->ends_at->isSameMinute(now()->addDays(7)));
        $this->assertSame('trial', $institution->subscription_status);
        $this->assertSame('+923001234567', $institution->phone);

        $owner = $institution->owner;
        Notification::assertSentTo($owner, ApplicationApproved::class);

        // Use the emailed link
        auth()->logout();
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->get("/welcome/{$token}?email=".urlencode($owner->email))->assertOk();
        $this->post('/welcome', ['token' => $token, 'email' => $owner->email, 'password' => 'NewSecret#2026', 'password_confirmation' => 'NewSecret#2026'])
            ->assertRedirect('/app/iqra-model/dashboard');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_application_can_be_approved_once_and_rejected_applications_create_nothing(): void
    {
        $admin = $this->superAdmin();
        $this->post('/register', $this->applicationData());
        $this->post('/register', $this->applicationData(['desired_slug' => 'other-school', 'institution_name' => 'Other']));
        [$first, $second] = InstitutionApplication::query()->orderBy('id')->get();

        $this->approve($first, $admin);
        $this->approve($first->fresh(), $admin)->assertStatus(302);
        $this->assertSame(1, Institution::query()->count());

        $this->actingAs($admin)->post("/admin/applications/{$second->uuid}/reject", ['reason' => 'Could not verify the school', 'notify' => true])
            ->assertRedirect('/admin/applications');
        $this->assertSame(InstitutionApplication::REJECTED, $second->fresh()->status);
        $this->assertSame(1, Institution::query()->count());
    }

    public function test_only_super_admin_reaches_platform_management(): void
    {
        [$a, $owner] = $this->makeInstitution();
        // The admin area is hidden from institution users entirely.
        foreach (['/admin/applications', '/admin/institutions', '/admin/plans', '/admin/payments', '/admin/quotations', '/admin/settings'] as $url) {
            $this->actingAs($owner)->get($url)->assertNotFound();
        }
        $this->actingAs($owner)->post("/admin/institutions/{$a->id}/extend", ['mode' => 'days', 'days' => 365])->assertNotFound();
        $this->actingAs($owner)->post("/admin/institutions/{$a->id}/branches", ['name' => 'X', 'code' => 'X'])->assertNotFound();
        $this->assertSame(1, Subscription::query()->where('institution_id', $a->id)->count());
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    public function test_lifecycle_expiring_grace_locked_and_data_is_kept(): void
    {
        [$a, $owner] = $this->makeInstitution(); // 7-day trial
        $teacher = $this->makeStaff($a, 'teacher');
        $dash = "/app/{$a->slug}/dashboard";

        // Day 1: trial, countdown visible
        $this->actingAs($owner)->get($dash)->assertOk()->assertInertia(fn (Assert $p) => $p->where('subscription.status', 'trial')->where('subscription.expiring', true)->where('subscription.can_write', true));

        // Day 8: grace — read-only. Reads work, writes are bounced with a toast.
        $this->travel(8)->days();
        $this->actingAs($owner)->get($dash)->assertOk()->assertInertia(fn (Assert $p) => $p->where('subscription.status', 'grace')->where('subscription.can_write', false));
        $this->actingAs($owner)->from($dash)->post("/app/{$a->slug}/billing/payments", [])->assertSessionHasErrors('receipt'); // renewal still allowed
        $this->actingAs($owner)->from($dash)->post("/app/{$a->slug}/branch", ['branch_id' => $a->mainBranch()->id])->assertRedirect(); // switching branch changes no data
        Route::middleware(['web', 'tenant', 'auth', 'subscription'])->post('/app/{institution}/__write-probe', fn () => 'written')->name('tenant.write-probe');
        $this->actingAs($owner)->from($dash)->post("/app/{$a->slug}/__write-probe")->assertRedirect($dash)
            ->assertSessionHas('toast', fn ($t) => $t['type'] === 'error');

        // Billing can still accept a payment during grace
        $this->actingAs($owner)->get("/app/{$a->slug}/billing")->assertOk();

        // Day 11: locked — owner is sent to billing, staff see the locked screen
        $this->travel(3)->days();
        $this->actingAs($owner)->get($dash)->assertRedirect("/app/{$a->slug}/billing");
        $this->actingAs($teacher)->get($dash)->assertStatus(423)->assertInertia(fn (Assert $p) => $p->component('tenant/suspended')->where('status', 'locked'));

        // Long after: nothing is ever deleted
        $this->travel(400)->days();
        $this->assertNotNull(Institution::query()->find($a->id));
        $this->assertNotNull(User::query()->find($teacher->id));
        $this->assertSame(1, Branch::query()->withoutGlobalScopes()->where('institution_id', $a->id)->count());
    }

    public function test_extension_after_expiry_starts_today_and_before_expiry_stacks(): void
    {
        [$a] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $trialEnd = $a->subscription_ends_at;

        // Before expiry: stacks on top of the trial — no paid day is lost.
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/extend", ['mode' => 'days', 'days' => 30])->assertRedirect();
        $this->assertTrue($a->fresh()->subscription_ends_at->isSameMinute($trialEnd->copy()->addDays(30)));
        $this->assertSame('trial', $a->fresh()->subscription_status, 'Still labelled trial until the trial period ends');
        $this->travel(8)->days();
        $this->artisan('taleem:sync-subscriptions');
        $this->assertSame('active', $a->fresh()->subscription_status, 'Queued period takes over with no gap');

        // After expiry (in grace): starts from now.
        $this->travel(40)->days();
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/extend", ['mode' => 'days', 'days' => 30])->assertRedirect();
        $this->assertTrue($a->fresh()->subscription_ends_at->isSameMinute(now()->addDays(30)));
        $this->assertSame('active', $a->fresh()->subscription_status);
    }

    public function test_suspend_and_reactivate(): void
    {
        [$a, $owner] = $this->makeInstitution();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/suspend", ['reason' => 'Requested by owner'])->assertRedirect();
        $this->actingAs($owner)->get("/app/{$a->slug}/billing")->assertOk()->assertInertia(fn (Assert $p) => $p->where('subscription.status', 'suspended'));

        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/reactivate")->assertRedirect();
        $this->actingAs($owner)->get("/app/{$a->slug}/dashboard")->assertOk();
    }

    // ── Payments ──────────────────────────────────────────────────────

    public function test_payment_submission_and_approval_extends_from_the_right_date(): void
    {
        Storage::fake('local');
        [$a, $owner] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $trialEnd = $a->subscription_ends_at;

        $this->actingAs($owner)->post("/app/{$a->slug}/billing/payments", [
            'plan_id' => $a->plan_id, 'duration_days' => 30, 'amount' => 5000, 'method' => 'jazzcash',
            'transaction_ref' => 'TX123456', 'paid_on' => now()->toDateString(), 'payer_phone' => '+923001112233',
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $payment = SubscriptionPayment::query()->sole();
        $this->assertSame(SubscriptionPayment::SUBMITTED, $payment->status);
        $this->assertSame('+923001112233', $payment->payer_phone);
        Notification::assertSentTo($admin, PaymentSubmitted::class);

        // Same transaction ID can't be submitted twice
        $this->actingAs($owner)->post("/app/{$a->slug}/billing/payments", [
            'plan_id' => $a->plan_id, 'duration_days' => 30, 'amount' => 5000, 'method' => 'jazzcash',
            'transaction_ref' => 'TX123456', 'paid_on' => now()->toDateString(), 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ])->assertSessionHasErrors('transaction_ref');

        $this->actingAs($admin)->get("/admin/payments/{$payment->uuid}")->assertOk();
        $this->actingAs($admin)->post("/admin/payments/{$payment->uuid}/approve", ['days' => 30])->assertRedirect();

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::APPROVED, $payment->status);
        $this->assertSame($admin->id, $payment->verified_by);
        $this->assertTrue($a->fresh()->subscription_ends_at->isSameMinute($trialEnd->copy()->addDays(30)));
        $this->assertSame(1, Subscription::query()->where('payment_id', $payment->id)->count());

        // Approving twice does nothing more
        $this->actingAs($admin)->post("/admin/payments/{$payment->uuid}/approve", ['days' => 30]);
        $this->assertSame(1, Subscription::query()->where('payment_id', $payment->id)->count());
    }

    public function test_rejected_payment_needs_a_reason_and_does_not_extend(): void
    {
        [$a] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $end = $a->subscription_ends_at;
        $payment = SubscriptionPayment::query()->create(['institution_id' => $a->id, 'plan_id' => $a->plan_id, 'duration_days' => 30, 'amount' => 100, 'method' => 'cash', 'transaction_ref' => 'C1', 'paid_on' => now()]);

        $this->actingAs($admin)->post("/admin/payments/{$payment->uuid}/reject", ['notes' => ''])->assertSessionHasErrors('notes');
        $this->actingAs($admin)->post("/admin/payments/{$payment->uuid}/reject", ['notes' => 'No such transaction'])->assertRedirect();

        $this->assertSame(SubscriptionPayment::REJECTED, $payment->fresh()->status);
        $this->assertTrue($a->fresh()->subscription_ends_at->equalTo($end));
    }

    public function test_staff_without_billing_permission_cannot_pay_and_billing_is_tenant_isolated(): void
    {
        [$a] = $this->makeInstitution('School A');
        [$b, $ownerB] = $this->makeInstitution('School B');
        $teacher = $this->makeStaff($a, 'teacher');
        SubscriptionPayment::query()->create(['institution_id' => $a->id, 'plan_id' => $a->plan_id, 'duration_days' => 30, 'amount' => 100, 'method' => 'cash', 'transaction_ref' => 'A-ONLY', 'paid_on' => now()]);

        $this->actingAs($teacher)->get("/app/{$a->slug}/billing")->assertForbidden();
        $this->actingAs($teacher)->post("/app/{$a->slug}/billing/payments", [])->assertForbidden();

        // Owner of B can't open A's billing, and sees none of A's payments in their own.
        $this->actingAs($ownerB)->get("/app/{$a->slug}/billing")->assertNotFound();
        $this->actingAs($ownerB)->get("/app/{$b->slug}/billing")->assertOk()->assertInertia(fn (Assert $p) => $p->has('payments', 0));
    }

    // ── Plans, branches, impersonation, notices ───────────────────────

    public function test_branch_creation_respects_plan_limit(): void
    {
        [$a] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/plan", ['plan_id' => Plan::query()->where('slug', 'starter')->value('id')]);
        // Starter allows 1 branch, already used by the main branch.

        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/branches", ['name' => 'Second Campus', 'code' => 'SC'])->assertSessionHasErrors();
        $this->assertSame(1, Branch::query()->withoutGlobalScopes()->where('institution_id', $a->id)->count());

        $growth = Plan::query()->where('slug', 'growth')->value('id');
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/plan", ['plan_id' => $growth])->assertRedirect();
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/branches", ['name' => 'Second Campus', 'code' => 'sc'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', ['institution_id' => $a->id, 'code' => 'SC', 'is_main' => false]);
    }

    public function test_plan_modules_gate_institution_features(): void
    {
        [$a] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/plan", ['plan_id' => Plan::query()->where('slug', 'starter')->value('id')]);
        $this->assertNotContains('exams', Institution::query()->find($a->id)->enabledModules()); // Starter has no exams

        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/plan", ['plan_id' => Plan::query()->where('slug', 'growth')->value('id')]);
        $this->assertContains('exams', Institution::query()->find($a->id)->enabledModules());
    }

    public function test_plan_in_use_is_deactivated_not_deleted(): void
    {
        [$a] = $this->makeInstitution();
        $admin = $this->superAdmin();
        $starter = Plan::query()->findOrFail($a->plan_id);

        $this->actingAs($admin)->delete("/admin/plans/{$starter->id}")->assertRedirect();
        $this->assertSame('inactive', $starter->fresh()->status);

        $this->actingAs($admin)->post('/admin/plans', [
            'name' => 'Temp', 'duration_days' => 30, 'trial_days' => 7, 'status' => 'active', 'modules' => ['fees'], 'features' => ['One'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $temp = Plan::query()->where('name', 'Temp')->firstOrFail();
        $this->actingAs($admin)->delete("/admin/plans/{$temp->id}");
        $this->assertNull(Plan::query()->find($temp->id));
    }

    public function test_impersonation_is_audited_and_returns_to_admin(): void
    {
        [$a, $owner] = $this->makeInstitution();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/institutions/{$a->id}/impersonate")->assertRedirect($owner->homeUrl());
        $this->assertAuthenticatedAs($owner);
        $this->assertSame($admin->id, session('impersonator_id'));

        // Sensitive account actions are blocked while viewing as someone else
        $this->put('/account/password', ['current_password' => 'password', 'password' => 'Another#Pass1', 'password_confirmation' => 'Another#Pass1'])->assertForbidden();

        $this->post('/impersonation/stop')->assertRedirect("/admin/institutions/{$a->id}");
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(AuditLog::query()->where('action', 'impersonation_started')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'impersonation_stopped')->exists());
    }

    public function test_stop_impersonation_requires_a_real_impersonation(): void
    {
        [, $owner] = $this->makeInstitution();
        $this->actingAs($owner)->post('/impersonation/stop')->assertForbidden();
    }

    public function test_subscription_notices_are_sent_once_per_stage(): void
    {
        [$a, $owner] = $this->makeInstitution();
        $owner->forceFill(['email' => 'owner@example.com'])->save();

        $this->artisan('taleem:subscription-notices')->assertSuccessful();
        $this->artisan('taleem:subscription-notices')->assertSuccessful();
        Notification::assertSentToTimes($owner, SubscriptionNotice::class, 1); // expiring_7

        $this->travel(5)->days();
        $this->artisan('taleem:subscription-notices');
        $this->travel(1)->days();
        $this->artisan('taleem:subscription-notices');
        $this->travel(2)->days();
        $this->artisan('taleem:subscription-notices');
        $this->artisan('taleem:subscription-notices');

        // expiring_7, expiring_3 (day 5 → 2 left), expiring_1 (day 6), expired (day 8)
        Notification::assertSentToTimes($owner, SubscriptionNotice::class, 4);
        $this->assertSame(4, \DB::table('subscription_notices')->where('institution_id', $a->id)->count());
    }

    public function test_sync_command_updates_cached_status(): void
    {
        [$a] = $this->makeInstitution();
        $this->travel(9)->days();
        $this->artisan('taleem:sync-subscriptions')->assertSuccessful();
        $this->assertSame('grace', $a->fresh()->subscription_status);
        $this->assertSame('grace', app(SubscriptionService::class)->stateFor($a->fresh())->status);
    }
}
