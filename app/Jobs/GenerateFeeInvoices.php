<?php

namespace App\Jobs;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Fees\FeeGenerationRun;
use App\Models\Institution;
use App\Modules\Fees\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Bulk fee generation for large selections, processed by the queue (cron drains it every minute). */
class GenerateFeeInvoices implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $institutionId, public int $runId) {}

    public function handle(TenantContext $tenant, BranchContext $branch, InvoiceService $invoices): void
    {
        $institution = Institution::query()->findOrFail($this->institutionId);
        $tenant->runAs($institution, function () use ($branch, $invoices) {
            $run = FeeGenerationRun::query()->withoutGlobalScope('branch')->findOrFail($this->runId);
            $branch->set(Branch::query()->findOrFail($run->branch_id));
            try {
                $invoices->processRun($run);
            } finally {
                $branch->set(null);
            }
        });
    }
}
