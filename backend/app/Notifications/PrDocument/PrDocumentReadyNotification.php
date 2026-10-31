<?php

namespace App\Notifications\PrDocument;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use App\Support\PrDocumentType;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PrDocumentReadyNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $docNo,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly PrDocumentType $type = PrDocumentType::Inquiry,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sourceLabel = $this->type->sourceLabel($this->mailLocale);

        return $this->quoteMailMessage(
            mailKey: 'pr_document_ready',
            locale: $this->mailLocale,
            viewData: [
                'docNo' => $this->docNo,
                'listUrl' => $this->listUrl,
                'sourceLabel' => $sourceLabel,
                'prType' => $this->type->value,
            ],
            subjectParams: [
                'doc' => $this->docNo,
                'source' => $sourceLabel,
            ],
            htmlView: 'emails.pr-document.ready',
            plainView: 'emails.pr-document.ready-plain',
        );
    }
}
