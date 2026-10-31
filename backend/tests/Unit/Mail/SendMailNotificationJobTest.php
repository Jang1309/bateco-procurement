<?php

namespace Tests\Unit\Mail;

use App\Jobs\SendMailNotificationJob;
use App\Services\MailService;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\Support\TestMailNotification;
use Tests\TestCase;

class SendMailNotificationJobTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_job_normalizes_to_and_cc_and_uses_mail_queue(): void
    {
        $job = new SendMailNotificationJob(
            ['a@company.com', 'A@company.com'],
            new TestMailNotification,
            'mail_notification_failed',
            ['k' => 'v'],
            ['a@company.com', 'c@company.com'],
        );

        $this->assertSame(['a@company.com'], $job->to);
        $this->assertSame(['c@company.com'], $job->cc);
        $this->assertSame('mail', $job->queue);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120, 300], $job->backoff);
    }

    public function test_handle_calls_send_with_to_cc_and_log_context(): void
    {
        $mail = Mockery::mock(MailService::class);
        $notification = new TestMailNotification;
        $job = new SendMailNotificationJob(
            'a@company.com',
            $notification,
            'mail_notification_failed',
            ['foo' => 'bar'],
            ['c@company.com'],
        );

        $mail->shouldReceive('send')
            ->once()
            ->with(['a@company.com'], $notification, ['c@company.com'], ['foo' => 'bar']);

        $job->handle($mail);
        $this->addToAssertionCount(1);
    }

    public function test_failed_logs_to_cc_notification_and_context(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'custom_mail_failed'
                    && ($context['to'] ?? null) === ['a@company.com']
                    && ($context['cc'] ?? null) === ['c@company.com']
                    && ($context['biz'] ?? null) === 1
                    && isset($context['notification'], $context['error']);
            });

        $job = new SendMailNotificationJob(
            'a@company.com',
            new TestMailNotification,
            'custom_mail_failed',
            ['biz' => 1],
            ['c@company.com'],
        );
        $job->failed(new RuntimeException('boom'));
        $this->addToAssertionCount(1);
    }

    public function test_unique_id_uses_log_context_when_present(): void
    {
        $job = new SendMailNotificationJob(
            'a@company.com',
            new TestMailNotification,
            'mail_notification_failed',
            ['mail_unique_id' => 'request_inquiry:abc'],
        );

        $this->assertSame('request_inquiry:abc', $job->uniqueId());
    }

    public function test_unique_id_fallback_is_stable_uuid_not_recycled_object_hash(): void
    {
        $ids = [];
        for ($i = 0; $i < 8; $i++) {
            $job = new SendMailNotificationJob(
                'a@company.com',
                new TestMailNotification,
            );
            $ids[] = $job->uniqueId();
            unset($job);
        }

        $this->assertCount(8, array_unique($ids));
    }
}
