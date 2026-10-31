<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationSupplierMilestoneNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $mailKey,
        private readonly string $requestCode,
        private readonly string $quotationCode,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $actorUsername,
        private readonly ?string $expiredDate = null,
        private readonly ?string $cancelReason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $viewData = [
            'mailKey' => $this->mailKey,
            'actorUsername' => $this->actorUsername,
            'requestCode' => $this->requestCode,
            'quotationCode' => $this->quotationCode,
            'listUrl' => $this->listUrl,
            'expiredDate' => $this->expiredDate,
            'cancelReason' => $this->cancelReason,
        ];

        return $this->quoteMailMessage(
            mailKey: $this->mailKey,
            locale: $this->mailLocale,
            viewData: $viewData,
            subjectParams: [
                'request' => $this->requestCode,
                'quotation' => $this->quotationCode,
            ],
            htmlView: 'emails.quote-management.quotation-supplier-milestone',
            plainView: 'emails.quote-management.quotation-supplier-milestone-plain',
        );
    }
}
