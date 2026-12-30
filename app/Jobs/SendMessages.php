<?php

namespace App\Jobs;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Institution;
use App\Modules\Communication\MessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends a batch's queued SMS in short bursts (shared hosting: the cron drains the
 * queue for ~50 s each minute). Re-dispatches itself while messages remain.
 */
class SendMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public int $institutionId, public int $batchId) {}

    public function handle(TenantContext $tenant, MessagingService $messaging): void
    {
        $institution = Institution::query()->find($this->institutionId);
        if (! $institution || $institution->isClosed()) {
            return;
        }
        $tenant->runAs($institution, function () use ($messaging) {
            $batch = MessageBatch::query()->find($this->batchId);
            if (! $batch) {
                return;
            }
            // Messages for the school's own phone are collected by the phone, not sent from here.
            $phoneProviders = MessageProvider::query()->where('driver', 'taleem_phone')->pluck('id');
            $started = microtime(true);
            while (microtime(true) - $started < 40) {
                $next = Message::query()->where('batch_id', $batch->id)->where('status', 'queued')->whereNotIn('provider_id', $phoneProviders)->orderBy('id')->limit(20)->get();
                if ($next->isEmpty()) {
                    break;
                }
                foreach ($next as $m) {
                    $messaging->deliver($m);
                }
            }
            $batch->refreshCounts();
            if (Message::query()->where('batch_id', $batch->id)->where('status', 'queued')->whereNotIn('provider_id', $phoneProviders)->exists()) {
                self::dispatch($this->institutionId, $this->batchId)->delay(now()->addSeconds(5));
            }
        });
    }
}
