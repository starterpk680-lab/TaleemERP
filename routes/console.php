<?php

use App\Core\Permissions\PermissionSynchronizer;
use App\Core\Tenancy\TenantContext;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Fees\InvoiceService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Hostinger cron (every minute):
|   /usr/bin/php ~/taleemerp/artisan schedule:run
|
| Hostinger disables proc_open, so scheduled work runs IN-PROCESS via
| Schedule::call() + Artisan::call() (Schedule::command() would spawn a
| child process and fail). There are no long-running workers on shared
| hosting, so the queue is drained in short bursts.
*/
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))
    ->name('drain-queue')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(fn () => Artisan::call('queue:prune-failed', ['--hours' => 720]))->name('prune-failed-jobs')->daily();
Schedule::call(fn () => Artisan::call('auth:clear-resets'))->name('clear-password-resets')->everyFifteenMinutes();
Schedule::call(fn () => Artisan::call('taleem:sync-subscriptions'))->name('sync-subscriptions')->hourly()->withoutOverlapping(30);
Schedule::call(fn () => Artisan::call('taleem:subscription-notices'))->name('subscription-notices')->dailyAt('04:00'); // 09:00 Pakistan time

Schedule::call(fn () => Artisan::call('taleem:late-fees'))->name('late-fees')->dailyAt('19:30'); // 00:30 Pakistan time

Artisan::command('taleem:late-fees', function () {
    $count = 0;
    Institution::query()->where('status', 'active')->each(function ($institution) use (&$count) {
        if (! $institution->hasModule('fees')) {
            return;
        }
        $count += app(TenantContext::class)->runAs($institution, fn () => app(InvoiceService::class)->applyLateFees($institution));
    });
    $this->info("Late fee updated on {$count} invoices.");
})->purpose('Apply the late fee rule to overdue fee invoices');

Artisan::command('taleem:sync-permissions', function () {
    $count = app(PermissionSynchronizer::class)->sync();
    $this->info("Synced {$count} permissions.");
})->purpose('Sync the permissions table with the permission registry');

Artisan::command('taleem:create-super-admin {email} {--name=Super Admin}', function (string $email) {
    $password = $this->secret('Password (min 8 characters)');

    if (! is_string($password) || strlen($password) < 8) {
        $this->error('Password must be at least 8 characters.');

        return 1;
    }

    $user = User::query()->firstOrNew(['email' => strtolower($email)]);
    $user->fill(['name' => (string) $this->option('name'), 'password' => $password, 'status' => User::STATUS_ACTIVE]);
    $user->user_type = User::TYPE_SUPER_ADMIN;
    $user->institution_id = null;
    $user->email_verified_at = now();
    $user->save();

    $this->info("Super Admin ready: {$user->email}");

    return 0;
})->purpose('Create or reset the platform Super Admin account');
