<?php

namespace Tests\Feature;

use App\Core\Audit\AuditLogger;
use App\Http\Middleware\RecordSlowRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Phase 10: a slow or broken audit database never holds up the user, and System status says why. */
class PerformanceTest extends TestCase
{
    public function test_broken_audit_database_does_not_break_the_action_and_is_reported(): void
    {
        $real = config('database.connections.logs.database');
        config(['database.connections.logs.database' => 'taleem_missing_logs_db']);
        DB::purge('logs');
        Cache::forget('audit:failing');
        app(AuditLogger::class)->log('test.action', null, 'Something happened'); // no exception
        $this->assertStringContainsString('taleem_missing_logs_db', Cache::get('audit:failing')['error']);
        config(['database.connections.logs.database' => $real]);
        DB::purge('logs');

        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('checks.audit_db.ok', true)
            ->has('checks.audit_db.last_failure.error')); // shown in red until a day has passed
    }

    public function test_system_status_times_the_audit_database_and_slow_pages_name_the_slowest_query(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('checks.audit_db.ok', true)->where('checks.audit_db.separate', false)->has('checks.audit_db.connect_ms'));

        // A request over the threshold is recorded with its slowest query.
        Cache::forget('perf:slow');
        $mw = new RecordSlowRequests;
        $req = Request::create('/slow-test', 'POST');
        $req->server->set('REQUEST_TIME_FLOAT', microtime(true) - 2);
        $mw->handle($req, function () {
            DB::select('select 1 as one');

            return response('ok');
        });
        $row = Cache::get('perf:slow')[0];
        $this->assertSame('/slow-test', $row['path']);
        $this->assertStringContainsString('select 1', $row['slowest']['sql']);
    }
}
