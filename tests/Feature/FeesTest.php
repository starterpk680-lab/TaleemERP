<?php

namespace Tests\Feature;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Jobs\GenerateFeeInvoices;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Accounts\Expense;
use App\Models\Accounts\ExpenseCategory;
use App\Models\Branch;
use App\Models\Fees\FeeGenerationRun;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Fees\Scholarship;
use App\Models\Fees\StudentFeeHistory;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Fees\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeesTest extends TestCase
{
    private Institution $school;

    private User $owner;

    private int $tuition;

    private int $exam;

    /** @var array<string, Student> */
    private array $kids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Karachi'));
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A']])->assertSessionHasNoErrors();
        $this->get($this->url('fees/structure'))->assertOk(); // creates default fee heads
        [$this->tuition, $this->exam] = $this->inTenant(fn () => [FeeHead::query()->where('code', 'TUITION')->value('id'), FeeHead::query()->where('code', 'EXAM')->value('id')]);
        $section = $this->inTenant(fn () => SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->firstOrFail());
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());

        // Two siblings (same father mobile) and one other child.
        foreach ([['Ahmed', '0300 1112233', 3000, 'none', 0], ['Fatima', '0300 1112233', 3000, 'percent', 10], ['Bilal', '0321 4445566', 2500, 'none', 0]] as [$name, $phone, $fee, $dt, $dv]) {
            $this->post($this->url('students'), [
                'name' => $name, 'gender' => $name === 'Fatima' ? 'female' : 'male', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $section->id,
                'father' => ['name' => "Father of {$name}", 'phone' => $phone], 'mother' => ['name' => "Mother of {$name}"],
                'fees' => [['fee_head_id' => $this->tuition, 'amount' => $fee, 'discount_type' => $dt, 'discount_value' => $dv, 'discount_reason' => $dv ? 'Sibling' : null], ['fee_head_id' => $this->exam, 'amount' => 800, 'discount_type' => 'none']],
            ])->assertSessionHasNoErrors();
            $this->kids[$name] = $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->latest('id')->first());
        }
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    private function generateMonth(string $period = '2026-12'): void
    {
        $this->post($this->url('fees/generate'), ['kind' => 'monthly', 'period' => $period, 'scope' => 'all', 'issue_date' => "{$period}-01", 'due_date' => "{$period}-10"])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function invoice(string $kid, string $period = '2026-12'): FeeInvoice
    {
        return $this->inTenant(fn () => FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $this->kids[$kid]->id)->where('period', $period)->where('status', '!=', 'cancelled')->firstOrFail());
    }

    public function test_app_collects_fees_shares_the_receipt_and_records_expenses(): void
    {
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $f = $this->invoice('Fatima');
        $token = $this->owner->createToken('phone')->plainTextToken;
        $api = fn () => $this->withToken($token);

        // Find by father's mobile, then the family's open invoices.
        $api()->getJson('/api/v1/admin/fees/collect/search?q=0300 1112233')->assertOk()->assertJsonCount(2, 'students');
        $api()->getJson("/api/v1/admin/fees/collect?student={$a->student_id}")->assertOk()
            ->assertJsonCount(2, 'family')->assertJsonPath('family.1.invoices.0.balance', 2700)->assertJsonPath('methods.cash', 'Cash')->assertJsonPath('can.discount', true);

        // The website's checks: over-payment and missing wallet reference are refused.
        $api()->postJson('/api/v1/admin/fees/collect', ['lines' => [$a->id => ['amount' => 3500]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertUnprocessable()->assertJsonValidationErrors("lines.{$a->id}");
        $api()->postJson('/api/v1/admin/fees/collect', ['lines' => [$a->id => ['amount' => 3000]], 'paid_on' => '2026-12-09', 'method' => 'jazzcash'])->assertUnprocessable()->assertJsonValidationErrors('reference');

        // One family receipt; a repeated tap (same key) takes the money once.
        $body = ['lines' => [$a->id => ['amount' => 3000], $f->id => ['amount' => 1000]], 'paid_on' => '2026-12-09', 'method' => 'cash'];
        $r = $api()->postJson('/api/v1/admin/fees/collect', $body, ['Idempotency-Key' => 'collect-000001'])->assertCreated()
            ->assertJsonPath('receipt.amount', 4000)->assertJsonPath('receipt.student', 'Ahmed')->json('receipt');
        $api()->postJson('/api/v1/admin/fees/collect', $body, ['Idempotency-Key' => 'collect-000001'])->assertCreated();
        $this->inTenant(fn () => $this->assertSame(2, FeePayment::query()->withoutGlobalScope('branch')->count()));
        $this->assertStringEndsWith("/api/v1/admin/fees/receipts/{$r['group']}/pdf", $r['pdf_url']);

        // The receipt as a PDF (to share on WhatsApp) and in the receipts list.
        $pdf = $api()->get("/api/v1/admin/fees/receipts/{$r['group']}/pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $list = $api()->getJson('/api/v1/admin/fees/payments')->assertOk()->assertJsonPath('totals.amount', 4000)->assertJsonPath('can.reverse', true)->json();
        $this->assertSame($r['group'], $list['items']['data'][0]['receipt_group']);
        $this->assertArrayHasKey('pdf_url', $list['items']['data'][0]);

        // Reversing needs a reason, then opens the invoices again.
        $api()->postJson("/api/v1/admin/fees/receipts/{$r['group']}/reverse", ['reason' => 'x'])->assertUnprocessable();
        $api()->postJson("/api/v1/admin/fees/receipts/{$r['group']}/reverse", ['reason' => 'Wrong student'])->assertOk();
        $this->assertSame('unpaid', $a->fresh()->status);

        // Expenses: list (makes the default categories), add one with a bill photo.
        $cats = $api()->getJson('/api/v1/admin/expenses')->assertOk()->assertJsonPath('can.create', true)->json('categories');
        $api()->withHeaders(['Accept' => 'application/json'])->post('/api/v1/admin/expenses', [
            'category_id' => $cats[0]['id'], 'spent_on' => '2026-12-09', 'amount' => 1500, 'method' => 'cash', 'payee' => 'Ali Stationers',
            'attachment' => UploadedFile::fake()->image('bill.jpg', 300, 400),
        ])->assertCreated()->assertJsonPath('expense.status', 'approved');
        $api()->postJson('/api/v1/admin/expenses', ['category_id' => $cats[0]['id'], 'spent_on' => '2027-01-01', 'amount' => 10, 'method' => 'cash'])->assertUnprocessable()->assertJsonValidationErrors('spent_on');
        $api()->getJson('/api/v1/admin/expenses')->assertJsonPath('totals.approved', 1500)->assertJsonPath('items.data.0.payee', 'Ali Stationers');

        // Not for staff without fee permissions.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $t = $teacher->createToken('phone')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($t)->getJson('/api/v1/admin/fees/collect')->assertForbidden();
        $this->withToken($t)->postJson('/api/v1/admin/fees/collect', $body)->assertForbidden();
        $this->withToken($t)->getJson('/api/v1/admin/expenses')->assertForbidden();
    }

    public function test_monthly_generation_uses_profiles_and_never_duplicates(): void
    {
        $this->generateMonth();
        $this->inTenant(fn () => $this->assertSame(3, FeeInvoice::query()->withoutGlobalScope('branch')->count()));
        $f = $this->invoice('Fatima');
        $this->assertSame(['3000.00', '300.00', '2700.00'], [$f->subtotal, $f->discount, $f->total]); // exam fee is not monthly
        $this->assertStringStartsWith('INV-', $f->invoice_no);

        // Running again creates nothing.
        $this->generateMonth();
        $this->inTenant(fn () => $this->assertSame(3, FeeInvoice::query()->withoutGlobalScope('branch')->count()));
        $this->get($this->url('fees/generate?run='.$this->inTenant(fn () => FeeGenerationRun::query()->withoutGlobalScope('branch')->latest('id')->value('id'))))
            ->assertInertia(fn (Assert $p) => $p->where('run.created', 0)->where('run.skipped', 3)->where('run.status', 'done'));

        // A cancelled month can be generated again for that student.
        $this->post($this->url("fees/invoices/{$f->id}/cancel"), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors();
        $this->generateMonth();
        $this->inTenant(fn () => $this->assertSame(4, FeeInvoice::query()->withoutGlobalScope('branch')->count()));
    }

    public function test_one_off_fees_from_profile_or_fixed_amount(): void
    {
        $this->post($this->url('fees/generate'), ['kind' => 'one_off', 'scope' => 'all', 'title' => 'Mid-term exam', 'heads' => [['fee_head_id' => $this->exam, 'source' => 'profile']], 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(['800.00'], FeeInvoice::query()->withoutGlobalScope('branch')->pluck('total')->unique()->values()->all()));

        $annual = $this->inTenant(fn () => FeeHead::query()->where('code', 'ANNUAL')->value('id'));
        $this->post($this->url('fees/generate'), ['kind' => 'one_off', 'scope' => 'students', 'student_ids' => [$this->kids['Bilal']->id], 'heads' => [['fee_head_id' => $annual, 'source' => 'fixed', 'amount' => 1500]], 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame(4, FeeInvoice::query()->withoutGlobalScope('branch')->count()));
        // Same one-off again → skipped.
        $this->post($this->url('fees/generate'), ['kind' => 'one_off', 'scope' => 'all', 'title' => 'Mid-term exam', 'heads' => [['fee_head_id' => $this->exam, 'source' => 'profile']], 'issue_date' => '2026-12-01', 'due_date' => '2026-12-15']);
        $this->inTenant(fn () => $this->assertSame(4, FeeInvoice::query()->withoutGlobalScope('branch')->count()));
    }

    public function test_family_pays_together_with_one_receipt(): void
    {
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $f = $this->invoice('Fatima');

        $this->get($this->url("fees/collect?student={$a->student_id}"))->assertInertia(fn (Assert $p) => $p->has('family', 2)->where('family.1.invoices.0.balance', 2700));

        // Over-payment is refused.
        $this->post($this->url('fees/collect'), ['lines' => [$a->id => ['amount' => 3500]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasErrors("lines.{$a->id}");
        // Wallet payments need a reference.
        $this->post($this->url('fees/collect'), ['lines' => [$a->id => ['amount' => 3000]], 'paid_on' => '2026-12-09', 'method' => 'jazzcash'])->assertSessionHasErrors('reference');

        $this->post($this->url('fees/collect'), ['lines' => [$a->id => ['amount' => 3000], $f->id => ['amount' => 1000]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->inTenant(function () use ($a, $f) {
            $payments = FeePayment::query()->withoutGlobalScope('branch')->get();
            $this->assertCount(2, $payments);
            $this->assertCount(1, $payments->pluck('receipt_group')->unique());
            $this->assertSame('paid', $a->fresh()->status);
            $this->assertSame('partial', $f->fresh()->status);
            $this->assertSame(1700.0, $f->fresh()->balance());
        });
        $group = $this->inTenant(fn () => FeePayment::query()->withoutGlobalScope('branch')->value('receipt_group'));
        $this->get($this->url("fees/receipts/{$group}"))->assertOk()->assertSee('Ahmed')->assertSee('Fatima')->assertSee('Rs 4,000');
        $pdf = $this->get($this->url("fees/receipts/{$group}/pdf"))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Vouchers show the remaining balance.
        $this->get($this->url("fees/vouchers?ids[]={$f->id}"))->assertOk()->assertSee('1,700')->assertSee('Bank copy');
    }

    public function test_counter_discount_needs_permission_and_reason(): void
    {
        $this->generateMonth();
        $b = $this->invoice('Bilal');
        $this->post($this->url('fees/collect'), ['lines' => [$b->id => ['amount' => 2000, 'discount' => 500]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasErrors('discount_reason');

        // A cashier who may collect but not give discounts.
        $cashier = $this->makeStaff($this->school, 'receptionist');
        $role = Role::query()->where('institution_id', $this->school->id)->where('key', 'receptionist')->first();
        DB::table('permission_role')->insert(['role_id' => $role->id, 'permission_id' => DB::table('permissions')->where('name', 'fees.collect')->value('id')]);
        $this->actingAs($cashier->fresh())->post($this->url('fees/collect'), ['lines' => [$b->id => ['amount' => 2000, 'discount' => 500]], 'paid_on' => '2026-12-09', 'method' => 'cash', 'discount_reason' => 'Hardship'])->assertSessionHasErrors('discount_reason');
        $this->actingAs($cashier->fresh())->post($this->url('fees/collect'), ['lines' => [$b->id => ['amount' => 500]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post($this->url('fees/collect'), ['lines' => [$b->id => ['amount' => 1500, 'discount' => 500]], 'paid_on' => '2026-12-09', 'method' => 'cash', 'discount_reason' => 'Hardship'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $this->inTenant(fn () => $b->fresh()->status));
    }

    public function test_reversal_reopens_invoices_and_paid_invoice_cannot_be_cancelled(): void
    {
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $this->post($this->url('fees/collect'), ['lines' => [$a->id => ['amount' => 3000]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post($this->url("fees/invoices/{$a->id}/cancel"), ['reason' => 'test'])->assertSessionHasErrors('invoice');

        $group = $this->inTenant(fn () => FeePayment::query()->withoutGlobalScope('branch')->value('receipt_group'));
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->post($this->url("fees/receipts/{$group}/reverse"), ['reason' => 'Wrong student'])->assertForbidden();
        $this->actingAs($this->owner)->post($this->url("fees/receipts/{$group}/reverse"), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post($this->url("fees/receipts/{$group}/reverse"), ['reason' => 'Wrong student selected'])->assertSessionHasNoErrors();
        $this->inTenant(function () use ($a) {
            $this->assertSame('unpaid', $a->fresh()->status);
            $this->assertSame('reversed', FeePayment::query()->withoutGlobalScope('branch')->value('status'));
            $this->assertSame(1, FeePayment::query()->withoutGlobalScope('branch')->count()); // nothing deleted
        });
        $this->post($this->url("fees/receipts/{$group}/reverse"), ['reason' => 'Wrong student again'])->assertSessionHasErrors('receipt');
    }

    public function test_installments(): void
    {
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $this->post($this->url("fees/invoices/{$a->id}/split"), ['installments' => [['due_date' => '2026-12-10', 'amount' => 1000], ['due_date' => '2027-01-10', 'amount' => 1000]]])->assertSessionHasErrors('installments');
        $this->post($this->url("fees/invoices/{$a->id}/split"), ['installments' => [['due_date' => '2026-12-10', 'amount' => 1500], ['due_date' => '2027-01-10', 'amount' => 1500]]])->assertSessionHasNoErrors();
        $this->inTenant(function () use ($a) {
            $this->assertSame('cancelled', $a->fresh()->status);
            $this->assertSame(2, FeeInvoice::query()->withoutGlobalScope('branch')->where('parent_id', $a->id)->where('status', 'unpaid')->count());
        });
        // The month stays protected: generating again doesn't re-charge Ahmed.
        $this->generateMonth();
        $this->inTenant(fn () => $this->assertSame(0, FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $a->student_id)->where('kind', 'monthly')->where('status', '!=', 'cancelled')->count()));
    }

    public function test_late_fees_fixed_and_per_day_with_grace_and_cap(): void
    {
        $this->generateMonth(); // due 10 Dec
        $this->put($this->url('settings/fees'), ['due_day' => 10, 'late_fee_type' => 'per_day', 'late_fee_amount' => 50, 'late_fee_max' => 300, 'grace_days' => 2, 'invoice_prefix' => 'INV-', 'expense_approval' => false, 'message_template' => 'Dear {guardian}, Rs {amount} for {student}.'])->assertSessionHasNoErrors();
        $service = app(InvoiceService::class);
        $this->assertSame(0, $this->inTenant(fn () => $service->applyLateFees($this->school->fresh(), CarbonImmutable::parse('2026-12-12'))));      // within grace
        $this->assertSame(3, $this->inTenant(fn () => $service->applyLateFees($this->school->fresh(), CarbonImmutable::parse('2026-12-15'))));      // 3 days late
        $this->assertSame('150.00', $this->invoice('Bilal')->late_fee);
        $this->assertSame('2650.00', $this->invoice('Bilal')->total);
        $this->inTenant(fn () => $service->applyLateFees($this->school->fresh(), CarbonImmutable::parse('2026-12-15'))); // idempotent
        $this->assertSame('150.00', $this->invoice('Bilal')->late_fee);
        $this->inTenant(fn () => $service->applyLateFees($this->school->fresh(), CarbonImmutable::parse('2027-01-30'))); // capped
        $this->assertSame('300.00', $this->invoice('Bilal')->late_fee);

        $this->artisan('taleem:late-fees')->assertSuccessful();
    }

    public function test_scholarship_sets_discount_for_future_invoices(): void
    {
        $this->post($this->url('fees/scholarships'), ['name' => 'Hafiz-e-Quran', 'discount_type' => 'percent', 'discount_value' => 50, 'is_active' => true])->assertSessionHasNoErrors();
        $sid = $this->inTenant(fn () => Scholarship::query()->value('id'));
        $this->post($this->url("fees/students/{$this->kids['Bilal']->id}/scholarships"), ['scholarship_id' => $sid])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('Scholarship granted: Hafiz-e-Quran', StudentFeeHistory::query()->where('student_id', $this->kids['Bilal']->id)->latest('id')->value('reason')));
        $this->generateMonth();
        $this->assertSame('1250.00', $this->invoice('Bilal')->total);
        $this->get($this->url("students/{$this->kids['Bilal']->id}"))->assertInertia(fn (Assert $p) => $p->has('ledger.scholarships', 1)->where('ledger.balance', 1250));

        $this->delete($this->url("fees/students/{$this->kids['Bilal']->id}/scholarships/{$sid}"), ['reason' => 'Completed'])->assertSessionHasNoErrors();
        $this->delete($this->url("fees/scholarships/{$sid}"))->assertSessionHasNoErrors();
    }

    public function test_fee_message_whatsapp_link(): void
    {
        $this->generateMonth();
        $m = $this->getJson($this->url("fees/students/{$this->kids['Fatima']->id}/message"))->assertOk()->json();
        $this->assertStringContainsString('Fatima', $m['text']);
        $this->assertStringContainsString('2,700', $m['text']);
        $this->assertStringContainsString('Dec 2026', $m['text']);
        $this->assertStringStartsWith('https://wa.me/923001112233?text=', $m['whatsapp']);
        $this->assertFalse($m['sms_available']);
    }

    public function test_expenses_approval_and_cashbook(): void
    {
        $this->put($this->url('settings/fees'), ['due_day' => 10, 'late_fee_type' => 'none', 'late_fee_amount' => 0, 'late_fee_max' => 0, 'grace_days' => 0, 'invoice_prefix' => 'INV-', 'expense_approval' => true, 'message_template' => 'x {student}'])->assertSessionHasNoErrors();
        $this->get($this->url('accounts/expenses'))->assertOk(); // seeds categories
        $cat = $this->inTenant(fn () => ExpenseCategory::query()->where('name', 'Electricity')->value('id'));

        $accountant = $this->makeStaff($this->school, 'accountant');
        $this->actingAs($accountant)->post($this->url('accounts/expenses'), ['category_id' => $cat, 'spent_on' => '2026-12-05', 'amount' => 5000, 'method' => 'cash', 'payee' => 'LESCO'])->assertSessionHasNoErrors();
        $e = $this->inTenant(fn () => Expense::query()->withoutGlobalScope('branch')->sole());
        $this->assertSame('pending', $e->status);

        // Fees in: 3000 on 1 Dec; reversed on 9 Dec.
        $this->actingAs($this->owner);
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $this->post($this->url('fees/collect'), ['lines' => [$a->id => ['amount' => 3000]], 'paid_on' => '2026-12-01', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->get($this->url('accounts/cashbook?from=2026-12-01&to=2026-12-09'))->assertInertia(fn (Assert $p) => $p->where('data.in', 3000)->where('data.out', 0)->where('data.closing', 3000));

        $this->post($this->url("accounts/expenses/{$e->id}/decide"), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $group = $this->inTenant(fn () => FeePayment::query()->withoutGlobalScope('branch')->value('receipt_group'));
        $this->post($this->url("fees/receipts/{$group}/reverse"), ['reason' => 'Cheque bounced'])->assertSessionHasNoErrors();
        $this->get($this->url('accounts/cashbook?from=2026-12-02&to=2026-12-09'))->assertInertia(fn (Assert $p) => $p->where('data.opening', 3000)->where('data.out', 8000)->where('data.closing', -5000)->has('data.rows', 2));
        $this->get($this->url('accounts/cashbook?from=2026-12-01&to=2026-12-09&export=csv'))->assertOk();
    }

    public function test_reports_and_exports(): void
    {
        $this->generateMonth('2026-11');
        $this->generateMonth();
        $b = $this->invoice('Bilal', '2026-11');
        $this->post($this->url('fees/collect'), ['lines' => [$b->id => ['amount' => 2500]], 'paid_on' => '2026-11-20', 'method' => 'cash']);

        $this->get($this->url('accounts/reports?tab=collection&from=2026-11-01&to=2026-12-09&group=month'))->assertInertia(fn (Assert $p) => $p->where('data.total', 2500)->where('data.rows.0.key', '2026-11'));
        $this->get($this->url('accounts/reports?tab=pending'))->assertInertia(fn (Assert $p) => $p->where('data.total', 3000 + 2700 + 3000 + 2700 + 2500));
        $this->get($this->url('accounts/reports?tab=defaulters&days=15'))->assertInertia(fn (Assert $p) => $p->has('data.rows', 2)->where('data.rows.0.balance', 3000)->where('data.rows.0.phone', '0300-1112233'));
        $this->get($this->url('accounts/reports?tab=summary&from=2026-11-01&to=2026-12-31'))->assertInertia(fn (Assert $p) => $p->where('data.fees', 2500)->has('data.rows', 2));
        $this->get($this->url('accounts/reports?tab=defaulters&export=xlsx'))->assertOk()->assertHeader('content-disposition');
        $this->get($this->url('fees/invoices?status=overdue'))->assertInertia(fn (Assert $p) => $p->where('summary.count', 2));
        $this->get($this->url('dashboard'))->assertInertia(fn (Assert $p) => $p->where('feesSummary.outstanding', 13900)->where('feesSummary.overdueStudents', 2));
    }

    public function test_queued_generation_job(): void
    {
        $session = $this->inTenant(fn () => AcademicSession::query()->firstOrFail());
        $run = $this->inTenant(function () use ($session) {
            app(BranchContext::class)->set(Branch::query()->first());

            return app(InvoiceService::class)->createRun(['kind' => 'monthly', 'period' => '2026-12', 'title' => 'Dec', 'scope' => 'all', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-10'], $session, $this->owner);
        });
        (new GenerateFeeInvoices($this->school->id, $run->id))->handle(app(TenantContext::class), app(BranchContext::class), app(InvoiceService::class));
        $this->assertSame(['done', 3], [$run->fresh()->status, $run->fresh()->created]);
        $this->getJson($this->url("fees/generate/runs/{$run->id}"))->assertJson(['status' => 'done', 'processed' => 3]);
    }

    public function test_permissions_module_and_isolation(): void
    {
        $this->generateMonth();
        $a = $this->invoice('Ahmed');
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->get($this->url('fees/collect'))->assertForbidden();
        $this->post($this->url('fees/generate'), ['kind' => 'monthly', 'period' => '2026-12', 'scope' => 'all', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-10'])->assertForbidden();

        [, $otherOwner] = $this->makeInstitution('Other School', 'other');
        $this->actingAs($otherOwner)->get("/app/other/fees/invoices/{$a->id}")->assertNotFound();
        $this->post('/app/other/fees/collect', ['lines' => [$a->id => ['amount' => 100]], 'paid_on' => '2026-12-09', 'method' => 'cash'])->assertSessionHasErrors('lines');
        $this->getJson('/app/other/fees/collect/search?q=Ahmed')->assertJson(['students' => []]);

        // A plan without the Fees module.
        $plan = Plan::query()->create(['name' => 'Basic', 'slug' => 'basic', 'max_students' => 100, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $plan->syncModules(['students']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();
        $this->actingAs($this->owner)->get($this->url('fees/invoices'))->assertForbidden();
    }
}
