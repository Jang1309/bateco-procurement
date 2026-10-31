<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationReviewRejectedNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $reviewCode,
        private readonly string $requestCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $rejectedByUsername,
        private readonly string $rejectionReason,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'quotation_review_rejected',
            locale: $this->mailLocale,
            viewData: [
                'rejectedByUsername' => $this->rejectedByUsername,
                'reviewCode' => $this->reviewCode,
                'requestCode' => $this->requestCode,
                'listUrl' => $this->listUrl,
                'rejectionReason' => $this->rejectionReason,
            ],
            subjectParams: ['review' => $this->reviewCode],
            htmlView: 'emails.quote-management.quotation-review-rejected',
            plainView: 'emails.quote-management.quotation-review-rejected-plain',
        );
    }
}
