<?php

namespace App\Jobs;

use App\Services\Inventory\InventoryBookQuantityImportService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInventoryBookQuantitiesImportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $timeout = 7200;

    public function __construct(public int $batchId, public string $action = 'preview')
    {
        $this->onQueue('imports');
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(8);
    }

    public function handle(InventoryBookQuantityImportService $imports): void
    {
        $result = $this->action === 'confirm'
            ? $imports->runConfirm($this->batchId)
            : $imports->runPreview($this->batchId);
        if ($result === 'busy') {
            $this->release(45);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(\App\Services\Inventory\InventoryImportBatchStore::class)->releaseExpiredLease($this->batchId);
    }
}
