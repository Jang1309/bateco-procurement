<?php

namespace App\Console\Commands;

use App\Services\QuoteManagement\QuoteDeadlineMailService;
use App\Services\QuoteManagement\QuotationRequestService;
use Illuminate\Console\Command;

class ProcessExpiredQuotationRequests extends Command
{
    protected $signature = 'quote-management:process-expired';

    protected $description = 'Apply expiry transitions for overdue RFQs and reconcile pending EstimatedDate audits';

    public function handle(
        QuotationRequestService $requestService,
        QuoteDeadlineMailService $deadlineService,
    ): int {
        $count = $requestService->processExpiredQuotationRequests();
        $reconcile = $deadlineService->reconcilePendingEstimatedDateAudits();
        $this->info(sprintf(
            'Processed %d expired quotation request(s); EstimatedDate outbox synced=%d conflict=%d failed=%d.',
            $count,
            $reconcile['synced'],
            $reconcile['conflict'],
            $reconcile['failed'],
        ));

        return self::SUCCESS;
    }
}
