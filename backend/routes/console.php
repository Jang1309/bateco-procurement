<?php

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
