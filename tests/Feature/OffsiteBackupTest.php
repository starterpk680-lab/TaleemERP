<?php

namespace Tests\Feature;

use App\Core\Backup\BackupService;
use App\Core\Backup\OffsiteCopy;
use App\Core\Monitoring\SystemStatus;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use ZipArchive;

class OffsiteBackupTest extends TestCase
{
    private const PASSWORD = 'Strong-Backup-Pass-91';

    protected function tearDown(): void
    {
        foreach ([...(glob(storage_path('app/backups/taleemerp-*taleemerp_test-*')) ?: []), ...(glob(storage_path('app/backups/tmp/*.zip')) ?: [])] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** @return list<Email> */
    private function sentEmails(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    public function test_pre_update_backups_are_kept_separately_from_nightly_ones(): void
    {
        $backups = app(BackupService::class);
        $this->artisan('taleem:backup', ['--keep' => 14])->assertSuccessful();
        $regularBefore = array_column($backups->list(BackupService::REGULAR), 'file');
        sleep(1);
        foreach (range(1, 3) as $i) {
            $this->artisan('taleem:backup', ['--kind' => 'update', '--keep' => 2])->assertSuccessful();
            sleep(1);
        }

        $mine = fn (array $list) => array_values(array_filter($list, fn ($b) => str_contains($b['file'], '-taleemerp_test-')));
        $updates = $mine($backups->list(BackupService::UPDATE));
        $regular = $mine($backups->list(BackupService::REGULAR));
        $this->assertCount(2, $updates, 'only the newest 2 pre-update copies are kept');
        $this->assertStringStartsWith('taleemerp-before-update-', $updates[0]['file']);
        $this->assertSame($regularBefore, array_column($backups->list(BackupService::REGULAR), 'file'), 'pre-update copies never push out nightly ones');
        $this->assertSame('regular', $regular[0]['kind']);

        // Pre-update copies are valid backups (same format, can be downloaded and restored).
        $this->assertStringStartsWith('-- TaleemERP backup', implode('', gzfile($backups->path($updates[0]['file']))));
        // System status health looks at the nightly kind only.
        $this->assertSame('regular', app(SystemStatus::class)->checks()['backup']['last']['kind']);
    }

    public function test_super_admin_sets_up_the_copy_and_the_password_is_never_stored_or_shown_in_plain_text(): void
    {
        $admin = $this->superAdmin();
        [, $owner] = $this->makeInstitution();

        $this->actingAs($admin)->put('/admin/system/offsite', ['email' => 'me@gmail.test', 'password' => ''])->assertSessionHasErrors('password');
        $this->actingAs($admin)->from('/admin/system')->put('/admin/system/offsite', ['email' => 'me@gmail.test', 'password' => 'short'])->assertSessionHasErrors('password');
        // The page shows them: its log list is "logErrors", so it never hides Inertia's "errors".
        $this->actingAs($admin)->get('/admin/system')->assertInertia(fn (Assert $p) => $p->has('logErrors'));
        $this->actingAs($admin)->put('/admin/system/offsite', ['email' => 'me@gmail.test', 'password' => self::PASSWORD])->assertSessionHasNoErrors();

        $raw = DB::table('platform_settings')->where('key', 'backup.offsite_password')->value('value');
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString(self::PASSWORD, (string) $raw);
        $this->assertSame(self::PASSWORD, app(OffsiteCopy::class)->password());

        $page = $this->actingAs($admin)->get('/admin/system');
        $page->assertOk()->assertInertia(fn (Assert $p) => $p->where('offsite.email', 'me@gmail.test')->where('offsite.configured', true)->missing('offsite.password'));
        $this->assertStringNotContainsString(self::PASSWORD, $page->getContent());
        $this->assertDatabaseMissing('audit_logs', ['description' => self::PASSWORD]);

        // Changing only the address keeps the password.
        $this->actingAs($admin)->put('/admin/system/offsite', ['email' => 'other@gmail.test', 'password' => ''])->assertSessionHasNoErrors();
        $this->assertSame(self::PASSWORD, app(OffsiteCopy::class)->password());

        $this->assertContains($this->actingAs($owner)->put('/admin/system/offsite', ['email' => 'x@x.test', 'password' => self::PASSWORD])->status(), [403, 404]);
        $this->assertSame('other@gmail.test', app(OffsiteCopy::class)->email());

        $this->actingAs($admin)->delete('/admin/system/offsite')->assertRedirect();
        $this->assertFalse(app(OffsiteCopy::class)->configured());
    }

    public function test_send_now_emails_an_encrypted_zip_that_opens_with_the_password(): void
    {
        config(['mail.default' => 'array']);
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put('/admin/system/offsite', ['email' => 'me@gmail.test', 'password' => self::PASSWORD]);

        $this->actingAs($admin)->post('/admin/system/offsite/send')->assertRedirect()->assertSessionHas('toast.type', 'success');

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $email = $emails[0];
        $this->assertSame('me@gmail.test', $email->getTo()[0]->getAddress());
        $this->assertStringNotContainsString(self::PASSWORD, (string) $email->getHtmlBody().$email->getTextBody(), 'password is never in the email');
        $attachments = $email->getAttachments();
        $this->assertCount(1, $attachments);
        $this->assertStringEndsWith('.zip', (string) $attachments[0]->getFilename());

        // Open it like 7-Zip would: wrong password fails, right password gives the real backup.
        $tmp = tempnam(sys_get_temp_dir(), 'bk').'.zip';
        file_put_contents($tmp, $attachments[0]->getBody());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $inner = $zip->getNameIndex(0);
        $this->assertStringEndsWith('.sql.gz', $inner);
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex(0)['encryption_method']);
        $zip->setPassword('wrong-password-123');
        $this->assertFalse(@$zip->getFromIndex(0));
        $zip->setPassword(self::PASSWORD);
        $gz = $zip->getFromIndex(0);
        $zip->close();
        @unlink($tmp);
        $this->assertSame(file_get_contents(app(BackupService::class)->path($inner)), $gz);
        $this->assertStringStartsWith('-- TaleemERP backup', gzdecode($gz));

        $last = app(OffsiteCopy::class)->last();
        $this->assertTrue($last['ok']);
        $this->assertSame([], glob(storage_path('app/backups/tmp/*.zip')) ?: [], 'temporary zip removed');
    }

    public function test_nightly_command_sends_the_copy_only_when_set_up(): void
    {
        config(['mail.default' => 'array']);
        $this->artisan('taleem:backup', ['--offsite' => true])->assertSuccessful();
        $this->assertCount(0, $this->sentEmails());

        app(OffsiteCopy::class)->configure('me@gmail.test', self::PASSWORD);
        $this->artisan('taleem:backup', ['--offsite' => true])->assertSuccessful();
        $this->assertCount(1, $this->sentEmails());
        $this->artisan('taleem:backup', ['--kind' => 'update'])->assertSuccessful();
        $this->assertCount(1, $this->sentEmails(), 'pre-update backups are not emailed');
    }

    public function test_too_large_or_failed_copies_are_reported_not_hidden(): void
    {
        config(['mail.default' => 'array', 'taleem.backup_email_max_mb' => 0.001]);
        $copy = app(OffsiteCopy::class);
        $copy->configure('me@gmail.test', self::PASSWORD);
        $file = app(BackupService::class)->create()['file'];

        $result = $copy->send($file);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('over the', $result['message']);
        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $this->assertCount(0, $emails[0]->getAttachments(), 'too large: a notice without the file');
        $this->assertStringContainsString('too large', strtolower((string) $emails[0]->getSubject()));

        // Mail server down: recorded, not thrown.
        config(['taleem.backup_email_max_mb' => 15, 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        $result = $copy->send($file);
        $this->assertFalse($result['ok']);
        $this->assertStringStartsWith('Not sent:', $result['message']);
        $this->assertFalse($copy->last()['ok']);
        $this->assertSame(0, PlatformSetting::query()->where('key', 'backup.offsite_password')->where('value', 'like', '%'.self::PASSWORD.'%')->count());
    }
}
