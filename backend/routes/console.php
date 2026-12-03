<?php

use App\Models\Subscription;
use App\Services\SubscriptionLifecycleService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (SubscriptionLifecycleService $service) {
    Subscription::whereIn('status', ['trial', 'active', 'grace_period'])
        ->chunkById(100, function ($subscriptions) use ($service) {
            foreach ($subscriptions as $subscription) {
                $service->syncStatus($subscription);
            }
        });
})->hourly();
