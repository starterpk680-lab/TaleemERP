<?php

namespace App\Console\Commands;

use App\Core\Subscription\SubscriptionService;
use App\Core\Subscription\SubscriptionState;
use App\Models\Institution;
use App\Notifications\SubscriptionNotice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Daily: expiry reminders at 7, 3 and 1 days, then "expired" and "locked" notices. Each sent once. */
class SendSubscriptionNotices extends Command
{
    protected $signature = 'taleem:subscription-notices';

    protected $description = 'Email institution owners about upcoming or past subscription expiry';

    public function handle(SubscriptionService $subscriptions): int
    {
        $sent = 0;
        $tz = config('taleem.timezone');

        Institution::query()->where('status', Institution::STATUS_ACTIVE)->with(['plan', 'owner'])->chunkById(200, function ($institutions) use ($subscriptions, $tz, &$sent) {
            foreach ($institutions as $institution) {
                if (! $institution->owner?->email) {
                    continue;
                }

                $state = $subscriptions->sync($institution);
                $current = $subscriptions->current($institution);
                if (! $current) {
                    continue;
                }

                $days = $state->endsAt ? (int) ceil(now()->diffInSeconds($state->endsAt, false) / 86400) : null;
                $kind = match (true) {
                    $state->status === SubscriptionState::LOCKED => 'locked',
                    $state->status === SubscriptionState::GRACE => 'expired',
                    $state->expiring && $days !== null && $days <= 1 => 'expiring_1',
                    $state->expiring && $days !== null && $days <= 3 => 'expiring_3',
                    $state->expiring => 'expiring_7',
                    default => null,
                };

                if ($kind === null) {
                    continue;
                }

                $inserted = DB::table('subscription_notices')->insertOrIgnore([
                    'institution_id' => $institution->id,
                    'subscription_id' => $current->id,
                    'kind' => $kind,
                    'sent_at' => now(),
                ]);

                if ($inserted === 0) {
                    continue; // already sent for this period
                }

                $date = ($kind === 'expired' ? $state->graceEndsAt : $state->endsAt)?->timezone($tz)->format('d M Y');

                try {
                    $institution->owner->notify(new SubscriptionNotice($institution, $kind, $date));
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        $this->info("Sent {$sent} notices.");

        return self::SUCCESS;
    }
}
