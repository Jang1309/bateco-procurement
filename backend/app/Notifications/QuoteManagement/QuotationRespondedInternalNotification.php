<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationRespondedInternalNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $requestCode,
        private readonly string $quotationCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $respondedByUsername,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'quotation_responded_internal',
            locale: $this->mailLocale,
            viewData: [
                'respondedByUsername' => $this->respondedByUsername,
                'requestCode' => $this->requestCode,
                'quotationCode' => $this->quotationCode,
                'listUrl' => $this->listUrl,
            ],
            subjectParams: ['quotation' => $this->quotationCode],
            htmlView: 'emails.quote-management.quotation-responded-internal',
            plainView: 'emails.quote-management.quotation-responded-internal-plain',
        );
    }
}
