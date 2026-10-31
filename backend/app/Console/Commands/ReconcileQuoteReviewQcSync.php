<?php

namespace App\Console\Commands;

use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Console\Command;

class ReconcileQuoteReviewQcSync extends Command
{
    protected $signature = 'quote-management:reconcile-qc-sync {--limit=100 : Max outbox rows to process}';

    protected $description = 'Reconcile Quotation Review ↔ Bravo QC sync outbox (pending/failed only)';

    public function handle(QuotationReviewService $service): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $stats = $service->reconcile($limit);

        $this->info(sprintf(
            'QC sync reconcile: processed=%d synced=%d failed=%d conflict=%d needs_ops=%d skipped=%d alerted=%d notified=%d',
            $stats['processed'],
            $stats['synced'],
            $stats['failed'],
            $stats['conflict'],
            $stats['needs_ops'],
            $stats['skipped'],
            $stats['alerted'] ?? 0,
            $stats['notified'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
