<?php

namespace App\Console\Commands;

use App\Core\Monitoring\SystemStatus;
use App\Core\Push\PushService;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Http;

/**
 * Checks a server (new or old) has everything TaleemERP needs, and says how to fix what is missing.
 *   php artisan taleem:doctor
 * Exit code 1 when something required is missing.
 */
class Doctor extends Command
{
    protected $signature = 'taleem:doctor {--no-web : Skip opening the website over the internet}';

    protected $description = 'Check this server is ready for TaleemERP (after installing or moving)';

    private int $failed = 0;

    private int $warned = 0;

    public function handle(SystemStatus $status, PushService $push): int
    {
        $this->info('TaleemERP doctor: '.base_path());
        $this->newLine();

        // PHP
        $this->check(version_compare(PHP_VERSION, '8.3.0', '>='), 'PHP '.PHP_VERSION, 'Choose PHP 8.3 or newer in the hosting panel (PHP Configuration).');
        $missing = array_values(array_filter(['pdo_mysql', 'mbstring', 'intl', 'gd', 'zip', 'fileinfo', 'openssl', 'curl'], fn ($e) => ! extension_loaded($e)));
        $this->check($missing === [], 'PHP extensions', 'Turn on in the hosting panel (PHP extensions): '.implode(', ', $missing));
        $this->check(class_exists(\ZipArchive::class) && defined('ZipArchive::EM_AES_256') && \ZipArchive::isEncryptionMethodSupported(\ZipArchive::EM_AES_256),
            'Encrypted ZIP (school backups)', 'The zip extension here cannot encrypt; school backups will be made unencrypted.', warn: true);

        // .env
        $this->check(filled(config('app.key')), 'APP_KEY set', 'Copy APP_KEY from the old server\'s .env (never make a new one when moving: saved SMS settings and school backups need the old key).');
        $this->check(config('app.env') === 'production' && ! config('app.debug'), 'APP_ENV=production, APP_DEBUG=false', 'Set APP_ENV=production and APP_DEBUG=false in .env.');
        $url = (string) config('app.url');
        $this->check(str_starts_with($url, 'https://'), "APP_URL {$url}", 'APP_URL must be the full https:// address of the website.');
        if (config('app.old_urls')) {
            $this->line('  · Old addresses still accepted: '.implode(', ', config('app.old_urls')));
        }

        // Databases
        $db = $status->checks();
        $this->check($db['database']['ok'], 'Main database', 'Check DB_HOST, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env.');
        $this->check($db['audit_db']['ok'], 'Logs database'.($db['audit_db']['separate'] ? ' (separate)' : ' (same as main)'), 'Check the LOG_DB_* settings in .env, or remove them to use the main database.');
        if ($db['database']['ok']) {
            /** @var Migrator $migrator */
            $migrator = app('migrator');
            $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = count(array_diff(array_map(fn ($f) => $migrator->getMigrationName($f), array_keys($migrator->getMigrationFiles([database_path('migrations')]))), $ran));
            $this->check($pending === 0, $pending ? "{$pending} database updates waiting" : 'Database up to date', 'Run: php artisan migrate --force');
            $this->check(User::query()->where('user_type', User::TYPE_SUPER_ADMIN)->exists(), 'Super admin account', 'Run: php artisan taleem:create-super-admin you@example.com');
        }

        // Files
        foreach (['storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $dir) {
            if (! is_writable(base_path($dir))) {
                $this->check(false, "{$dir} writable", "Run: chmod -R u+rwX {$dir}");
            }
        }
        $this->check(is_writable(storage_path('app')), 'Storage writable', 'Run: chmod -R u+rwX storage bootstrap/cache');
        $this->check($db['storage']['ok'], 'Disk space'.($db['storage']['free_mb'] !== null ? " ({$db['storage']['free_mb']} MB free)" : ''), 'Free some space or move to a bigger plan.', warn: true);
        $web = $this->webRoot();
        $index = $web ? @file_get_contents($web.'/index.php') : false;
        $this->check($index !== false && str_contains($index, 'candidates'), 'Website folder '.($web ?? '(not found)'),
            'Copy the public files: cp -r '.base_path('public').'/. <public_html>/ && cp '.base_path('deploy/public_html-index.php').' <public_html>/index.php');

        // Background work
        $this->check($db['scheduler']['ok'], 'Cron job (every minute)'.($db['scheduler']['last_run'] ? ', last run '.$db['scheduler']['last_run'] : ''),
            'Add a cron job every minute: '.PHP_BINARY.' '.base_path('artisan').' schedule:run', warn: ! $db['database']['ok']);
        $this->check($db['queue']['ok'], 'Job queue'.($db['queue']['pending'] !== null ? " ({$db['queue']['pending']} waiting, {$db['queue']['failed']} failed)" : ''), 'The cron job above runs the queue; check storage/logs/laravel.log for errors.', warn: true);
        $this->check(is_file(base_path('deploy/auto-update.sh')), 'Auto-update script', 'Reinstall the code from GitHub (release branch).');
        $this->check(is_dir(base_path('.git')), 'Installed from GitHub (updates work)', 'Install with deploy/install.sh so updates can be pulled from GitHub.', warn: true);

        // Services
        $mail = (string) config('mail.default');
        $this->check(! in_array($mail, ['log', 'array'], true) && filled(config('mail.mailers.smtp.host')), "Email ({$mail})", 'Set MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD and MAIL_FROM_ADDRESS in .env (an email account on the new hosting).', warn: true);
        $this->check($push->configured(), 'Phone notifications (Firebase)', 'Upload the Firebase key file outside public_html and set FCM_PROJECT_ID and FCM_CREDENTIALS in .env. Without it the apps get no notifications and the SMS phone must stay awake.', warn: true);

        // The website from outside
        if (! $this->option('no-web') && str_starts_with($url, 'https://')) {
            try {
                $ok = Http::timeout(15)->get(rtrim($url, '/').'/up')->successful();
            } catch (\Throwable) {
                $ok = false;
            }
            $this->check($ok, "Website opens at {$url}", 'Point the domain to this hosting (DNS) and turn on SSL (HTTPS) in the hosting panel. DNS changes can take a few hours.');
        }

        $this->newLine();
        if ($this->failed === 0) {
            $this->info($this->warned ? "Ready, with {$this->warned} thing(s) worth fixing (marked !)." : 'Everything is ready.');

            return self::SUCCESS;
        }
        $this->error("{$this->failed} thing(s) must be fixed (marked ✗). Fix them and run php artisan taleem:doctor again.");

        return self::FAILURE;
    }

    private function check(bool $ok, string $what, string $fix, bool $warn = false): void
    {
        if ($ok) {
            $this->line("  <fg=green>✓</> {$what}");

            return;
        }
        $warn ? $this->warned++ : $this->failed++;
        $this->line($warn ? "  <fg=yellow>!</> {$what}" : "  <fg=red>✗</> {$what}");
        $this->line("      → {$fix}");
    }

    /** The folder the web server serves (public_html). */
    private function webRoot(): ?string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $home = getenv('HOME') ?: dirname(base_path());
        foreach (array_filter([getenv('WEB_ROOT') ?: null, $host ? "{$home}/domains/{$host}/public_html" : null, "{$home}/public_html", base_path('public')]) as $dir) {
            if (is_file($dir.'/index.php')) {
                return $dir;
            }
        }

        return null;
    }
}
