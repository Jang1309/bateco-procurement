<?php

namespace App\Jobs;

use App\Services\MailService;
use App\Services\QuoteManagement\QuoteDeadlineMailService;
use App\Support\MailRecipients;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendMailNotificationJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 3600;

    /** @var list<string> */
    public array $to;

    /** @var list<string> */
    public array $cc;

    private string $uniqueKey;

    /**
     * @param  string|list<string>  $to
     * @param  string|list<string>  $cc
     * @param  array<string, mixed>  $logContext
     */
    public function __construct(
        string|array $to,
        public Notification $notification,
        public string $logKey = 'mail_notification_failed',
        public array $logContext = [],
        string|array $cc = [],
    ) {
        $recipients = MailRecipients::normalize($to, $cc);
        $this->to = $recipients['to'];
        $this->cc = $recipients['cc'];
        $this->onQueue('mail');

        $fromContext = trim((string) ($this->logContext['mail_unique_id'] ?? ''));
        $this->uniqueKey = $fromContext !== '' ? $fromContext : (string) Str::uuid();
    }

    public function uniqueId(): string
    {
        return $this->uniqueKey;
    }

    public function handle(MailService $mailService): void
    {
        if ($this->to === []) {
            return;
        }

        try {
            $mailService->send($this->to, $this->notification, $this->cc, $this->logContext);
            $this->markDeadlineMailStatus(sent: true);
        } catch (Throwable $e) {
            if ($this->attempts() >= $this->tries) {
                $this->markDeadlineMailStatus(sent: false, error: $e->getMessage());
            }
            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->markDeadlineMailStatus(sent: false, error: $exception->getMessage());

        $notificationKey = trim((string) ($this->logContext['quote_review_notification_key'] ?? ''));
        if ($notificationKey !== '') {
            try {
                $eventId = (int) ($this->logContext['quotation_review_approval_event_id'] ?? 0);
                app(\App\Services\QuoteManagement\QuotationReviewService::class)
                    ->releaseAfterMailJobFailed($notificationKey, $eventId > 0 ? $eventId : null);
            } catch (Throwable) {
            }
        }

        Log::warning($this->logKey, array_merge($this->logContext, [
            'to' => $this->to,
            'cc' => $this->cc,
            'notification' => $this->notification::class,
            'error' => $exception->getMessage(),
        ]));
    }

    private function markDeadlineMailStatus(bool $sent, string $error = ''): void
    {
        $mailLogId = (int) ($this->logContext['mail_log_id'] ?? 0);
        if ($mailLogId <= 0) {
            return;
        }

        try {
            $audit = app(QuoteDeadlineMailService::class);
            if ($sent) {
                $audit->markMailSent($mailLogId);
            } else {
                $audit->markMailFailed($mailLogId, $error !== '' ? $error : 'send_failed');
            }
        } catch (Throwable) {
        }
    }
}
