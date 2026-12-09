<?php

use App\Core\Permissions\PermissionSynchronizer;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Hostinger cron (every minute):
|   php /home/USER/domains/DOMAIN/taleemerp/artisan schedule:run >> /dev/null 2>&1
| There are no long-running workers on shared hosting, so the queue is
| drained in short bursts by the scheduler.
*/
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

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
