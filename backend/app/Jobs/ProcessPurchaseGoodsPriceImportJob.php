<?php

namespace App\Jobs;

use App\Services\Imports\GoodsPurchaseValueStatementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ProcessPurchaseGoodsPriceImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 7200;

    public int $tries = 1;

    public function __construct(
        public int $importBatchId,
    ) {
        $this->onQueue('imports');
    }

    public function handle(GoodsPurchaseValueStatementService $service): void
    {
        $row = DB::connection('procurement')->table('import_batches')->where('id', $this->importBatchId)->first();
        if (! $row) {
            throw new \RuntimeException("ImportBatch #{$this->importBatchId} not found.");
        }

        $batch = new \App\Models\ImportBatch;
        $batch->exists = true;
        $batch->setRawAttributes((array) $row, true);

        $service->handle($batch);
    }

    public function failed(\Throwable $exception): void
    {
        DB::connection('procurement')->table('import_batches')
            ->where('id', $this->importBatchId)
            ->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
