<?php

namespace App\Console\Commands;

use App\Services\PrDocumentService;
use Illuminate\Console\Command;

class DispatchPrDocumentMail extends Command
{
    protected $signature = 'pr-document:dispatch-mail';

    protected $description = 'Scan new/pending Bravo PR docs (PurHH/PurTT/PurNL) and queue ready mail';

    public function handle(PrDocumentService $prDocumentService): int
    {
        $count = $prDocumentService->processPending();
        $this->info("Dispatched {$count} PR document mail job(s).");

        return self::SUCCESS;
    }
}
