<?php

namespace App\Events;

use Illuminate\Notifications\Notification;

class MailNotificationSent
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  array<string, mixed>  $logContext
     */
    public function __construct(
        public readonly array $to,
        public readonly array $cc,
        public readonly Notification $notification,
        public readonly array $logContext = [],
    ) {}
}
