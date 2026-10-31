<?php

namespace Tests\Unit\RequestInquiry;

use App\Events\MailNotificationSent;
use App\Listeners\MarkPrDocumentMailSent;
use App\Repositories\RequestInquiryRepository;
use App\Services\PrDocumentService;
use Mockery;
use Tests\Support\TestMailNotification;
use Tests\TestCase;

class MarkRequestInquiryMailSentTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_marks_sent_on_success_event(): void
    {
        $repository = Mockery::mock(RequestInquiryRepository::class);
        $repository->shouldReceive('markSent')->once()->with('DOC-1');

        (new MarkPrDocumentMailSent($repository))->handle(new MailNotificationSent(
            ['a@company.com'],
            [],
            new TestMailNotification,
            [PrDocumentService::LOG_CONTEXT_BIZ_DOC_ID => 'DOC-1'],
        ));

        $this->addToAssertionCount(1);
    }

    public function test_ignores_events_without_pr_document_context(): void
    {
        $repository = Mockery::mock(RequestInquiryRepository::class);
        $repository->shouldNotReceive('markSent');

        (new MarkPrDocumentMailSent($repository))->handle(new MailNotificationSent(
            ['a@company.com'],
            [],
            new TestMailNotification,
            [],
        ));

        $this->addToAssertionCount(1);
    }
}
