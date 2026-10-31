<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationReviewSubmittedNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $reviewCode,
        private readonly string $requestCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $submittedByUsername,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'quotation_review_submitted',
            locale: $this->mailLocale,
            viewData: [
                'submittedByUsername' => $this->submittedByUsername,
                'reviewCode' => $this->reviewCode,
                'requestCode' => $this->requestCode,
                'listUrl' => $this->listUrl,
            ],
            subjectParams: ['review' => $this->reviewCode],
            htmlView: 'emails.quote-management.quotation-review-submitted',
            plainView: 'emails.quote-management.quotation-review-submitted-plain',
        );
    }
}
