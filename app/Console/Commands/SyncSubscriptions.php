<?php

namespace App\Console\Commands;

use App\Core\Subscription\SubscriptionService;
use App\Models\Institution;
use Illuminate\Console\Command;

class SyncSubscriptions extends Command
{
    protected $signature = 'taleem:sync-subscriptions';

    protected $description = 'Refresh cached subscription status for every institution';

    public function handle(SubscriptionService $subscriptions): int
    {
        $count = 0;
        Institution::query()->with('plan')->chunkById(200, function ($institutions) use ($subscriptions, &$count) {
            foreach ($institutions as $institution) {
                $subscriptions->sync($institution);
                $count++;
            }
        });

        $this->info("Synced {$count} institutions.");

        return self::SUCCESS;
    }
}
