<?php

namespace Tests\Feature;

use App\Core\Backup\BackupService;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/backups/taleemerp-taleemerp_test-*')) ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public function test_backup_command_writes_a_restorable_dump_and_prunes(): void
    {
        $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->artisan('taleem:backup', ['--keep' => 3])->assertSuccessful();
        $backups = app(BackupService::class);
        $file = $backups->list()[0]['file'];
        $this->assertStringContainsString('taleemerp_test', $file);

        $sql = implode('', gzfile($backups->path($file)));
        $this->assertStringStartsWith('-- TaleemERP backup', $sql);
        $this->assertStringContainsString('CREATE TABLE `institutions`', $sql);
        $this->assertStringContainsString("'al-noor'", $sql);
        $this->assertStringContainsString('-- end of backup', $sql);
        // Each statement is on one line, so restore can replay it line by line.
        foreach (explode("\n", trim($sql)) as $line) {
            $this->assertTrue(str_starts_with($line, '--') || str_ends_with($line, ';'), 'Broken line: '.substr($line, 0, 80));
        }
    }

    public function test_backup_names_are_validated(): void
    {
        $this->expectException(RuntimeException::class);
        app(BackupService::class)->path('../../.env');
    }

    public function test_health_endpoint_requires_the_token(): void
    {
        $this->get('/health/'.str_repeat('a', 32))->assertNotFound(); // no token configured
        config(['taleem.health_token' => str_repeat('s', 32)]);
        $this->get('/health/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/health/'.str_repeat('s', 32))->assertStatus(503)->assertJson(['status' => 'degraded', 'database' => true, 'scheduler' => false]);
        Cache::forever('scheduler:heartbeat', now()->toIso8601String());
        $this->get('/health/'.str_repeat('s', 32))->assertOk()->assertJson(['status' => 'ok']);
    }

    public function test_system_status_page_and_backup_download_are_super_admin_only(): void
    {
        [$school, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($owner)->get('/admin/system')->assertNotFound();

        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/system/backup')->assertRedirect()->assertSessionHas('toast.type', 'success');
        $file = app(BackupService::class)->list()[0]['file'];
        $this->actingAs($admin)->get('/admin/system')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/system')->where('checks.database.ok', true)->where('backups.0.file', $file)->has('app.php'));
        $this->actingAs($admin)->get('/admin/system/backups/'.$file)->assertOk()->assertHeader('content-type', 'application/gzip');
        $this->actingAs($admin)->get('/admin/system/backups/..%2F.env')->assertNotFound();
        $this->actingAs($owner)->get('/admin/system/backups/'.$file)->assertNotFound();
        $this->assertNotNull($school);
    }
}
