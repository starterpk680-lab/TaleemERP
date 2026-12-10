<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Reports\ReportCatalog;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PlansSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Karachi'));
        $this->seed(PlansSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->school = Institution::query()->where('slug', 'al-noor')->firstOrFail();
        $this->school->forceFill(['plan_id' => Plan::query()->where('slug', 'network')->value('id')])->save();
        $this->owner = User::query()->where('institution_id', $this->school->id)->where('is_owner', true)->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function url(string $p): string
    {
        return "/app/al-noor/{$p}";
    }

    public function test_every_report_runs_and_exports(): void
    {
        $this->get($this->url('reports'))->assertOk()->assertInertia(fn (Assert $a) => $a->component('tenant/reports/index')->has('groups', count(ReportCatalog::GROUPS)));
        foreach (array_keys(ReportCatalog::definitions()) as $key) {
            $this->get($this->url("reports/{$key}?from=2026-04-01&to=2026-12-10"))->assertOk()
                ->assertInertia(fn (Assert $a) => $a->component('tenant/reports/show')->where('report.key', $key)->has('result.rows'));
            $this->get($this->url("reports/{$key}/export?format=csv&from=2026-04-01&to=2026-12-10"))->assertOk();
        }
        $this->get($this->url('reports/class-strength'))->assertInertia(fn (Assert $a) => $a->where('result.totals.total', fn ($t) => $t > 0));
        $this->get($this->url('reports/fee-collection?from=2026-11-01&to=2026-12-10'))->assertInertia(fn (Assert $a) => $a->where('result.totals.amount', fn ($t) => $t > 0));
        $this->get($this->url('reports/exam-class-summary'))->assertInertia(fn (Assert $a) => $a->where('result.rows', fn ($r) => count($r) > 0));
        $this->assertStringStartsWith('%PDF', $this->get($this->url('reports/fee-defaulters/export?format=pdf'))->getContent());
        $this->get($this->url('reports/attendance-daily/export?format=print'))->assertOk()->assertSee('Daily attendance summary');
        $this->get($this->url('reports/class-strength/export?format=xlsx'))->assertOk()->assertHeader('content-disposition');
        $this->get($this->url('reports/not-a-report'))->assertNotFound();
    }

    public function test_reports_follow_permissions_and_modules(): void
    {
        $bilal = User::query()->where('institution_id', $this->school->id)->where('username', 'bilal')->firstOrFail(); // accountant
        $this->actingAs($bilal);
        $this->get($this->url('reports'))->assertOk()->assertInertia(fn (Assert $a) => $a->where('groups', fn ($g) => collect($g)->pluck('key')->contains('fees') && ! collect($g)->pluck('key')->contains('exams')));
        $this->get($this->url('reports/fee-collection'))->assertOk();
        $this->get($this->url('reports/exam-toppers'))->assertNotFound();

        $this->school->forceFill(['plan_id' => Plan::query()->where('slug', 'starter')->value('id')])->save();
        $this->actingAs($this->owner)->get($this->url('reports/library-overdue'))->assertNotFound();
        $parent = User::query()->where('institution_id', $this->school->id)->where('user_type', User::TYPE_PARENT)->firstOrFail();
        $this->actingAs($parent)->get($this->url('reports'))->assertForbidden();
    }
}
