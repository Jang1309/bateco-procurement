<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use App\Services\QuoteManagement\QuotationTemplateService;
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
        private readonly ?int $quotationId = null,
        private readonly ?int $customerId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->quoteMailMessage(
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

        // Notifications already in the queue may predate the template attachment.
        if (isset($this->quotationId, $this->customerId)) {
            // Both languages, the recipient's first: whoever fills the file may not read the account's language.
            foreach ($this->mailLocale === 'en' ? ['en', 'vi'] : ['vi', 'en'] as $locale) {
                $attachment = app(QuotationTemplateService::class)->attachmentForSupplier($this->quotationId, $this->customerId, $locale);
                $message->attachData($attachment['data'], $attachment['name'], ['mime' => QuotationTemplateService::MIME_TYPE]);
            }
        }

        return $message;
    }
}
