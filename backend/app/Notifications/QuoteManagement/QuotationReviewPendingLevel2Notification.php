<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationReviewPendingLevel2Notification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $reviewCode,
        private readonly string $requestCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $approvedByUsername,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'quotation_review_pending_level2',
            locale: $this->mailLocale,
            viewData: [
                'approvedByUsername' => $this->approvedByUsername,
                'reviewCode' => $this->reviewCode,
                'requestCode' => $this->requestCode,
                'listUrl' => $this->listUrl,
            ],
            subjectParams: ['review' => $this->reviewCode],
            htmlView: 'emails.quote-management.quotation-review-pending-level2',
            plainView: 'emails.quote-management.quotation-review-pending-level2-plain',
        );
    }
}
