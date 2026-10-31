<?php

namespace App\Notifications\QuoteManagement;

use App\Notifications\QuoteManagement\Concerns\BuildsQuoteMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuoteDeadlineNotification extends Notification
{
    use BuildsQuoteMailMessage;
    use Queueable;

    /**
     * @param  array<string, mixed>  $subjectParams
     * @param  array<string, mixed>  $summaryParams
     */
    public function __construct(
        private readonly string $mailKey,
        private readonly string $mailLocale,
        private readonly string $listUrl,
        private readonly ?string $requestCode = null,
        private readonly ?string $quotationCode = null,
        private readonly ?string $expiredDate = null,
        private readonly ?int $pendingCount = null,
        private readonly array $subjectParams = [],
        private readonly array $summaryParams = [],
        private readonly ?string $itemCode = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->quoteMailMessage(
            mailKey: $this->mailKey,
            locale: $this->mailLocale,
            viewData: [
                'mailKey' => $this->mailKey,
                'listUrl' => $this->listUrl,
                'requestCode' => $this->requestCode,
                'quotationCode' => $this->quotationCode,
                'expiredDate' => $this->expiredDate,
                'pendingCount' => $this->pendingCount,
                'itemCode' => $this->itemCode,
                'summaryParams' => $this->summaryParams,
            ],
            subjectParams: $this->subjectParams,
            htmlView: 'emails.quote-management.quote-deadline',
            plainView: 'emails.quote-management.quote-deadline-plain',
        );
    }
}
