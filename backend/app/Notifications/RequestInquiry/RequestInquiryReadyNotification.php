<?php

namespace App\Notifications\RequestInquiry;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RequestInquiryReadyNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    public function __construct(
        private readonly string $docNo,
        private readonly string $mailLocale,
        private readonly string $listUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: 'request_inquiry_ready',
            locale: $this->mailLocale,
            viewData: [
                'docNo' => $this->docNo,
                'listUrl' => $this->listUrl,
            ],
            subjectParams: ['doc' => $this->docNo],
            htmlView: 'emails.request-inquiry.ready',
            plainView: 'emails.request-inquiry.ready-plain',
        );
    }
}
