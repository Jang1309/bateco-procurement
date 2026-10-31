<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationSentToSupplierNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $requestCode,
        private readonly string $quotationCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $sentByUsername,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'quotation_sent_supplier',
            locale: $this->mailLocale,
            viewData: [
                'sentByUsername' => $this->sentByUsername,
                'requestCode' => $this->requestCode,
                'quotationCode' => $this->quotationCode,
                'listUrl' => $this->listUrl,
            ],
            subjectParams: ['request' => $this->requestCode],
            htmlView: 'emails.quote-management.quotation-sent-to-supplier',
            plainView: 'emails.quote-management.quotation-sent-to-supplier-plain',
        );
    }
}
