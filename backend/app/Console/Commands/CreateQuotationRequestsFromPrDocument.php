<?php

namespace App\Console\Commands;

use App\Services\PrDocumentService;
use Illuminate\Console\Command;

class CreateQuotationRequestsFromPrDocument extends Command
{
    protected $signature = 'pr-document:create-quotation-requests';

    protected $description = 'Scan Bravo PR docs (PurHH/PurTT/PurNL) and auto-create quotation requests per purchasing officer';

    public function handle(PrDocumentService $prDocumentService): int
    {
        $count = $prDocumentService->autoCreateQuotationRequests();
        $this->info("Created {$count} quotation request(s) from PR documents.");

        return self::SUCCESS;
    }
}
