<?php

use App\Repositories\RequestInquiryRepository;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('quote-management:process-expired')
    ->dailyAt('00:05')
    ->withoutOverlapping();
Schedule::command('quote-management:send-deadline-mails')
    ->dailyAt('00:15')
    ->withoutOverlapping();
Schedule::command('quote-management:reconcile-qc-sync --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping();
Schedule::command('pr-document:dispatch-mail')
    ->everyFiveSeconds()
    ->withoutOverlapping(2);
Schedule::command('pr-document:create-quotation-requests')
    ->hourly()
    ->withoutOverlapping(50);

Artisan::command('request-inquiry:sync-details', function (RequestInquiryRepository $repository) {
    $total = 0;
    foreach ($repository->listAllPrBizDocIds() as $bizDocId) {
        $total += $repository->syncDetails($bizDocId);
        $repository->completeHeaderIfAllSelected($bizDocId);
    }
    $this->info("Inserted {$total} detail rows.");
})->purpose('Recompute request_inquiries_detail for every active Bravo PR doc; completes headers whose lines all have a selected supplier');

// Catches selections whose Bravo update failed at approval time.
Schedule::command('request-inquiry:sync-details')
    ->dailyAt('00:30')
    ->withoutOverlapping();
