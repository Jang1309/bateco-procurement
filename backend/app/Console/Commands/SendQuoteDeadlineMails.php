<?php

namespace App\Console\Commands;

use App\Services\QuoteManagement\QuoteDeadlineMailService;
use Illuminate\Console\Command;

class SendQuoteDeadlineMails extends Command
{
    protected $signature = 'quote-management:send-deadline-mails';

    protected $description = 'Send RFQ deadline reminders (T-3/T-1) and soft-lock mails for early quotation expiry';

    public function handle(QuoteDeadlineMailService $deadlineMailService): int
    {
        $result = $deadlineMailService->sendScheduledDeadlineMails();
        $this->info(sprintf(
            'Queued %d reminder mail(s), %d quotation soft-lock mail(s), and %d line soft-lock mail(s).',
            $result['reminders'],
            $result['soft_locks'],
            $result['line_soft_locks'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
