<?php

use App\Core\Permissions\PermissionSynchronizer;
use App\Core\Push\PushService;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Tenant\Communication\NoticeController;
use App\Models\Communication\Notice;
use App\Models\Communication\UserNotification;
use App\Models\Institution;
use App\Models\Marketing\MarketingProspect;
use App\Models\User;
use App\Modules\Attendance\AutoAbsent;
use App\Modules\Cms\IndexNow;
use App\Modules\Communication\AutoMessages;
use App\Modules\Communication\ResultMessages;
use App\Modules\Communication\SmsExpiry;
use App\Modules\Communication\SmsPhoneAlerts;
use App\Modules\Communication\SmsPhoneSelfTest;
use App\Modules\Communication\SmsPhoneWaker;
use App\Modules\Communication\SmsPushJobs;
use App\Modules\Diary\DiaryService;
use App\Modules\Fees\InvoiceService;
use App\Modules\Marketing\MarketingInbox;
use App\Modules\Marketing\Outreach;
use App\Modules\Marketing\OutreachSms;
use App\Modules\Platform\Archive\SchoolClosure;
use App\Modules\Reminders\ReminderService;
use App\Support\LocalDate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Laravel\Sanctum\PersonalAccessToken;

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

Schedule::call(fn () => Artisan::call('taleem:daily-communication'))->name('daily-communication')->dailyAt('04:30'); // 09:30 Pakistan time

Artisan::command('taleem:daily-communication', function () {
    $notices = 0;
    $reminders = 0;
    $today = LocalDate::today();
    Institution::query()->where('status', 'active')->each(function ($institution) use (&$notices, &$reminders, $today) {
        app(TenantContext::class)->runAs($institution, function () use ($institution, &$notices, &$reminders, $today) {
            // Scheduled notices whose day has come.
            if ($institution->hasModule('communication')) {
                Notice::query()->whereNull('notified_at')->where('publish_on', '<=', $today->toDateString())->each(function ($notice) use (&$notices) {
                    app(NoticeController::class)->notifyNow($notice);
                    $notices++;
                });
                $settings = app(InstitutionSettings::class);
                if ($institution->hasModule('fees') && (int) $settings->get($institution, 'notifications.fee_reminder_day', 10) === $today->day) {
                    $reminders += app(AutoMessages::class)->feeReminders();
                }
            }
            UserNotification::query()->where('created_at', '<', now()->subDays(90))->delete();
        });
    });
    $this->info("Notices announced: {$notices}. Fee reminder SMS queued: {$reminders}.");
})->purpose('Announce scheduled notices, send monthly fee reminder SMS, prune old notifications');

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

// Monitoring heartbeat: System status shows when the cron last ran.
// Keeps the website warm: shared hosting stops idle PHP workers, so the first visit after a
// quiet spell (or a browser waking a sleeping tab) used to wait for a cold start.
Schedule::call(function () {
    try {
        Http::timeout(15)->withHeaders(['User-Agent' => 'TaleemERP-keepwarm'])->get(rtrim((string) config('app.url'), '/').'/up');
    } catch (Throwable) {
        // The next run tries again.
    }
})->name('keep-warm')->everyFiveMinutes()->when(fn () => app()->environment('production'));

Schedule::call(fn () => Cache::forever('scheduler:heartbeat', now()->toIso8601String()))
    ->name('scheduler-heartbeat')
    ->everyMinute();

// Nightly database backup (no mysqldump on shared hosting; see BackupService),
// then the encrypted copy emailed off the server when set up (System status → Off-server copy).
Schedule::call(fn () => Artisan::call('taleem:backup', ['--keep' => (int) config('taleem.backup_keep', 14), '--offsite' => true]))
    ->name('nightly-backup')
    ->dailyAt('21:00') // 02:00 Pakistan time
    ->withoutOverlapping(60);

// App sign-ins unused for 180 days are removed (the phone simply asks to sign in again).
Schedule::call(fn () => PersonalAccessToken::query()->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(180))->orWhere(fn ($w) => $w->whereNull('last_used_at')->where('created_at', '<', now()->subDays(180))))->delete())
    ->name('prune-app-tokens')
    ->dailyAt('21:30');

// Scheduled diary entries are published (and parents notified) when their time comes.
Schedule::call(fn () => app(DiaryService::class)->releaseDue())
    ->name('diary-release')
    ->everyMinute()
    ->withoutOverlapping(5);

// Remembered app request keys (safe retries) are only needed for a short while.
Schedule::call(fn () => DB::table('api_idempotency_keys')->where('created_at', '<', now()->subDays(2))->delete())
    ->name('prune-idempotency-keys')
    ->dailyAt('21:20');

// Phone notifications that could not be sent at once are retried every minute.
Schedule::call(fn () => app(PushService::class)->flush())
    ->name('push-retry')
    ->everyMinute()
    ->withoutOverlapping(5);
// Remembered app screens live at most 10 minutes: remove expired rows so the table stays small.
Schedule::call(fn () => DB::table('cache')->where('expiration', '<', time())->delete())
    ->name('prune-remembered-screens')->everyTenMinutes()->withoutOverlapping(10);

// Keep the web server warm: shared hosting stops idle PHP processes, making the next click take seconds.
Schedule::call(function () {
    try {
        Http::timeout(20)->withHeaders(['User-Agent' => 'TaleemERP keep-warm'])->get(rtrim((string) config('app.url'), '/').'/warm');
    } catch (Throwable) {
        // the site may be in maintenance or the host may block it; nothing to do
    }
})->name('keep-web-warm')->everyTwoMinutes()->withoutOverlapping(2);

// Closed schools whose 90 days are over: back up, check the backup, then delete permanently.
Schedule::call(fn () => SchoolClosure::purgeDue())->name('purge-closed-schools')->dailyAt('21:00')->withoutOverlapping(120); // 02:00 Pakistan time

// Marketing (Super Admin): one follow-up for schools that did not reply, spaced sending inside
// working hours and the daily limit, and reading replies from the info@ inbox (read-only).
// Nothing runs until schools have been added.
Schedule::call(function () {
    if (! MarketingProspect::query()->exists()) {
        return;
    }
    app(OutreachSms::class)->sync();
    $outreach = app(Outreach::class);
    $outreach->queueFollowUps();
    $outreach->sendDue();
    if (MarketingProspect::query()->whereNotIn('status', ['new', 'queued'])->exists() && app(MarketingInbox::class)->configured()) {
        app(MarketingInbox::class)->check();
    }
})->name('marketing')->everyFiveMinutes()->withoutOverlapping(15);

// IndexNow: tell Bing (also behind ChatGPT search and Copilot) when website pages changed.
// Many edits in a row become one message; live site only.
Schedule::call(function () {
    $indexNow = app(IndexNow::class);
    if ($indexNow->enabled() && $indexNow->due()) {
        $indexNow->submit();
    }
})->name('indexnow')->everyTenMinutes()->withoutOverlapping(10);

// Result SMS to parents, a while after results are published (see Settings → Notifications).
Schedule::call(fn () => ResultMessages::sendDue())
    ->name('result-sms')
    ->everyMinute()
    ->withoutOverlapping(10);

// Settings → Attendance → mark unmarked days absent (at each school's chosen time).
Schedule::call(fn () => AutoAbsent::runDue())
    ->name('auto-absent')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30);

// School SMS phones asleep in battery-saver mode: wake any that still have SMS waiting.
Schedule::call(fn () => app(SmsPhoneWaker::class)->sweep())
    ->name('sms-phone-wake')
    ->everyMinute()
    ->withoutOverlapping(5);
Schedule::call(fn () => DB::table('push_outbox')->where('created_at', '<', now()->subDays(7))->delete())
    ->name('prune-push-outbox')
    ->dailyAt('21:25');

// Homework reminders (evening: due tomorrow; morning: due today) at each school's chosen times.
Schedule::call(fn () => app(ReminderService::class)->runDue())
    ->name('homework-reminders')
    ->everyMinute()
    ->withoutOverlapping(10);
Schedule::call(fn () => DB::table('reminder_runs')->where('for_date', '<', now()->subDays(60))->delete())
    ->name('prune-reminder-runs')
    ->weeklyOn(0, '21:30');

// SMS the school's phone picked up but never confirmed (phone switched off mid-way) go back to the queue.
Schedule::call(fn () => SmsExpiry::run())->name('sms-expire')->everyMinute()->withoutOverlapping(5);
// SMS wait and the school's phone is silent: tell the owner, once. And a daily wake-up without an SMS.
Schedule::call(fn () => app(SmsPhoneAlerts::class)->run())->name('sms-phone-alerts')->everyMinute()->withoutOverlapping(5);
Schedule::call(fn () => app(SmsPhoneSelfTest::class)->run())->name('sms-phone-self-test')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::call(fn () => SmsPushJobs::takeBackSilent())->name('sms-phone-requeue')->everyFiveMinutes();
