<?php

namespace App\Listeners;

use App\Events\MailNotificationSent;
use App\Repositories\RequestInquiryRepository;
use App\Services\RequestInquiryService;

class MarkRequestInquiryMailSent
{
    public function __construct(
        private readonly RequestInquiryRepository $repository,
    ) {}

    public function handle(MailNotificationSent $event): void
    {
        $bizDocId = trim((string) ($event->logContext[RequestInquiryService::LOG_CONTEXT_BIZ_DOC_ID] ?? ''));
        if ($bizDocId === '') {
            return;
        }

        $this->repository->markSent($bizDocId);
    }
}
