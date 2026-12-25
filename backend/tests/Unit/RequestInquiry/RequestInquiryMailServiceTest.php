<?php

namespace Tests\Unit\RequestInquiry;

use App\Notifications\PrDocument\PrDocumentReadyNotification;
use App\Repositories\RequestInquiryRepository;
use App\Repositories\UserRepository;
use App\Services\MailService;
use App\Services\PrDocumentService;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class RequestInquiryMailServiceTest extends TestCase
{
    private RequestInquiryRepository $repository;

    private MailService $mail;

    private PrDocumentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = Mockery::mock(RequestInquiryRepository::class);
        $this->repository->shouldReceive('markSent')->byDefault();
        $this->repository->shouldReceive('syncDetails')->andReturn(0)->byDefault();
        $this->mail = Mockery::mock(MailService::class);
        $users = Mockery::mock(UserRepository::class);
        $this->service = new PrDocumentService($this->repository, $this->mail, $users);
        config([
            'services.pr_document.scan_batch_size' => 500,
            'services.pr_document.scan_max_batches' => 5,
            'services.pr_document.recovery_batch_size' => 200,
            'services.pr_document.max_queued_per_run' => 200,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_split_employee_ids(): void
    {
        $this->assertSame(['2121'], PrDocumentService::splitEmployeeIds('2121'));
        $this->assertSame(['2121', '667961'], PrDocumentService::splitEmployeeIds('2121,667961'));
        $this->assertSame(['2121', '667961'], PrDocumentService::splitEmployeeIds('2121, 667961'));
        $this->assertSame([], PrDocumentService::splitEmployeeIds(null));
        $this->assertSame([], PrDocumentService::splitEmployeeIds(''));
    }

    public function test_format_employee_display_labels(): void
    {
        $lookup = [
            '2121' => ['username' => 'NamNH', 'name' => 'Nguyễn Nam'],
            '667961' => ['username' => 'hoangnt', 'name' => 'Nguyễn Thị Hoàng'],
            '9' => ['username' => '', 'name' => 'Chỉ có tên'],
            '8' => ['username' => 'OnlyUser', 'name' => ''],
        ];

        $this->assertSame(
            'namnh · Nguyễn Nam',
            PrDocumentService::formatEmployeeDisplayLabels(['2121'], $lookup),
        );
        $this->assertSame(
            'namnh · Nguyễn Nam, hoangnt · Nguyễn Thị Hoàng',
            PrDocumentService::formatEmployeeDisplayLabels(['2121', '667961'], $lookup),
        );
        $this->assertSame('Chỉ có tên', PrDocumentService::formatEmployeeDisplayLabels(['9'], $lookup));
        $this->assertSame('onlyuser', PrDocumentService::formatEmployeeDisplayLabels(['8'], $lookup));
        $this->assertNull(PrDocumentService::formatEmployeeDisplayLabels(['missing'], $lookup));
        $this->assertNull(PrDocumentService::formatEmployeeDisplayLabels([], $lookup));
    }

    public function test_normalize_flag(): void
    {
        $this->assertSame(1, PrDocumentService::normalizeFlag(1));
        $this->assertSame(1, PrDocumentService::normalizeFlag('1'));
        $this->assertSame(1, PrDocumentService::normalizeFlag(true));
        $this->assertSame(0, PrDocumentService::normalizeFlag(0));
        $this->assertSame(0, PrDocumentService::normalizeFlag('0'));
        $this->assertSame(0, PrDocumentService::normalizeFlag(false));
        $this->assertSame(0, PrDocumentService::normalizeFlag(null));
        $this->assertSame(0, PrDocumentService::normalizeFlag(''));
    }

    public function test_skips_when_no_eligible_docs(): void
    {
        $this->stubScanPipeline([]);
        $this->mail->shouldNotReceive('queue');
        $this->repository->shouldNotReceive('firstOrCreate');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_skips_when_pur_employee_emails_cannot_be_resolved(): void
    {
        $this->stubScanPipeline([$this->pr(1, 'DOC-1', 'PR001', '2121', null)]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([]);
        $this->mail->shouldNotReceive('queue');
        $this->repository->shouldNotReceive('firstOrCreate');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_queues_single_to_and_empty_cc_when_employee_id_missing(): void
    {
        $this->stubScanPipeline([$this->pr(1, 'DOC-1', 'PR001', '2121', null)]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'buyer@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->with('DOC-1')->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once()->withArgs(function ($to, $notification, $logKey, $logContext, $cc): bool {
            return $to === ['buyer@company.com']
                && $cc === []
                && $notification instanceof PrDocumentReadyNotification
                && $logKey === 'pr_document_mail_failed'
                && ($logContext[PrDocumentService::LOG_CONTEXT_BIZ_DOC_ID] ?? null) === 'DOC-1';
        });

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_queues_multiple_to_from_comma_separated_pur_employee_id(): void
    {
        $this->stubScanPipeline([$this->pr(2, 'DOC-2', 'PR002', '2121,667961', null)]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'a@company.com',
            '667961' => 'b@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once()->withArgs(function ($to, $notification, $logKey, $logContext, $cc): bool {
            return $to === ['a@company.com', 'b@company.com'] && $cc === [];
        });

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_cc_from_employee_id_email(): void
    {
        $this->stubScanPipeline([$this->pr(3, 'DOC-3', 'PR003', '2121', '100')]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'buyer@company.com',
            '100' => 'creator@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once()->withArgs(function ($to, $notification, $logKey, $logContext, $cc): bool {
            return $to === ['buyer@company.com'] && $cc === ['creator@company.com'];
        });

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_does_not_cc_email_already_in_to(): void
    {
        $this->stubScanPipeline([$this->pr(4, 'DOC-4', 'PR004', '2121', '100')]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'same@company.com',
            '100' => 'same@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once()->withArgs(function ($to, $notification, $logKey, $logContext, $cc): bool {
            return $to === ['same@company.com'] && $cc === [];
        });

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_does_not_redispatch_when_already_sent(): void
    {
        $this->stubScanPipeline([$this->pr(5, 'DOC-5', 'PR005', '2121', null)]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'buyer@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->with('DOC-5')->andReturn(['is_sent_mail' => true]);
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_rediscovers_unsent_tracking_row(): void
    {
        $this->repository->shouldReceive('getCheckpoint')->andReturn('000000000000000A');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('000000000000000A');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->never();
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn(['DOC-6']);
        $this->repository->shouldReceive('listDocsByBizDocIds')->once()->with(['DOC-6'])->andReturn([
            $this->pr(6, 'DOC-6', 'PR006', '2121', null, rowVersion: '000000000000000A'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'buyer@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_mail_queue_failure_keeps_unsent(): void
    {
        $this->stubScanPipeline([$this->pr(7, 'DOC-7', 'PR007', '2121', null)]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([
            '2121' => 'buyer@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->repository->shouldNotReceive('markSent');
        $this->mail->shouldReceive('queue')->once()->andThrow(new RuntimeException('smtp down'));

        $this->assertSame(0, $this->service->processPending());
    }

    /**
     * @param  list<array<string, mixed>>  $docs
     */
    private function stubScanPipeline(array $docs): void
    {
        $this->repository->shouldReceive('getCheckpoint')->andReturn('0000000000000000');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('00000000000000FF');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->andReturn($docs);
        $this->repository->shouldReceive('saveCheckpoint')->zeroOrMoreTimes();
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
    }

    /**
     * @return array<string, mixed>
     */
    private function pr(
        int $id,
        string $bizDocId,
        string $docNo,
        string $pur,
        ?string $employeeId,
        int $status = 4,
        string $code = 'PR',
        string $rowVersion = '0000000000000001',
    ): array {
        return [
            'id' => $id,
            'biz_doc_id' => $bizDocId,
            'doc_no' => $docNo,
            'doc_code' => $code,
            'doc_status' => $status,
            'pur_employee_id' => $pur,
            'employee_id' => $employeeId,
            'row_version' => $rowVersion,
        ];
    }
}
