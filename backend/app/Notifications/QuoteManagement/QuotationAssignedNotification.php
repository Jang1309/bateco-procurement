<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use App\Support\PrDocumentType;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuotationAssignedNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    /**
     * @param  list<string>  $requestCodes
     */
    public function __construct(
        private readonly array $requestCodes,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly string $createdByUsername,
        private readonly ?PrDocumentType $sourceType = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $codes = array_values(array_filter(array_map('strval', $this->requestCodes)));
        $type = $this->sourceType ?? PrDocumentType::Inquiry;
        $sourceLabel = $type->sourceLabel($this->mailLocale);

        return $this->quoteMailMessage(
            mailKey: 'quotation_assigned',
            locale: $this->mailLocale,
            viewData: [
                'createdByUsername' => $this->createdByUsername,
                'requestCodes' => $codes,
                'listUrl' => $this->listUrl,
                'sourceLabel' => $sourceLabel,
            ],
            subjectParams: [],
            htmlView: 'emails.quote-management.quotation-assigned',
            plainView: 'emails.quote-management.quotation-assigned-plain',
        );
    }
}
