<?php

namespace Tests\Unit\RequestInquiry;

use App\Repositories\RequestInquiryRepository;
use App\Repositories\UserRepository;
use App\Services\MailService;
use App\Services\PrDocumentService;
use Mockery;
use Tests\TestCase;

class RequestInquiryScannerTest extends TestCase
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

    public function test_ignores_non_pr_doc_code(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000002', [
            $this->row(1, 'DOC-PO', 'PO', 4, '2121', '0000000000000001'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->with([])->andReturn([]);
        $this->mail->shouldNotReceive('queue');
        $this->repository->shouldNotReceive('firstOrCreate');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_detects_eligible_pr_and_queues(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000002', [
            $this->row(1, 'DOC-1', 'PR', 4, '2121', '0000000000000001'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_ineligible_pr_is_skipped_without_pending_table(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000002', [
            $this->row(1, 'DOC-1', 'PR', 4, '', '0000000000000001'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([]);
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_syncs_details_for_every_pr_even_when_not_mail_eligible(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000003', [
            $this->row(1, 'DOC-1', 'PR', 1, '', '0000000000000001'),
            $this->row(2, 'DOC-PO', 'PO', 4, '2121', '0000000000000002'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn([]);
        $this->repository->shouldReceive('syncDetails')->once()->with('DOC-1')->andReturn(3);
        $this->repository->shouldNotReceive('firstOrCreate');
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_mailed_pr_syncs_again_to_link_request_inquiry(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000002', [
            $this->row(1, 'DOC-1', 'PR', 4, '2121', '0000000000000001'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('firstOrCreate')->once()->with('DOC-1')->andReturn(['is_sent_mail' => false]);
        $this->repository->shouldReceive('syncDetails')->twice()->with('DOC-1')->andReturn(0);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_detail_sync_failure_does_not_block_mail(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000002', [
            $this->row(1, 'DOC-1', 'PR', 4, '2121', '0000000000000001'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('syncDetails')->twice()->andThrow(new \RuntimeException('bravo down'));
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_rowversion_change_on_same_id_is_detected_as_update(): void
    {
        $this->stubCursor('0000000000000001', '0000000000000003', [
            $this->row(1, 'DOC-1', 'PR', 4, '2121', '0000000000000002'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_status_update_arrives_as_new_rowversion(): void
    {
        $this->stubCursor('0000000000000004', '0000000000000006', [
            $this->row(2, 'DOC-2', 'PR', 4, '2121', '0000000000000005'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_does_not_query_history_before_checkpoint(): void
    {
        $this->repository->shouldReceive('getCheckpoint')->andReturn('0000000000001000');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('0000000000001001');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->once()
            ->with('0000000000001000', '0000000000001001', 500)
            ->andReturn([
                $this->row(1001, 'DOC-N', 'PR', 4, '2121', '0000000000001001'),
            ]);
        $this->repository->shouldReceive('saveCheckpoint')->with('0000000000001001')->atLeast()->once();
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('firstOrCreate')->once()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->once();

        $this->assertSame(1, $this->service->processPending());
    }

    public function test_checkpoint_advances_per_batch(): void
    {
        config([
            'services.pr_document.scan_batch_size' => 1,
            'services.pr_document.scan_max_batches' => 2,
        ]);
        $this->repository->shouldReceive('getCheckpoint')->andReturn('0000000000000000');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('0000000000000002');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->once()
            ->with('0000000000000000', '0000000000000002', 1)
            ->andReturn([$this->row(1, 'A', 'PR', 1, '2121', '0000000000000001')]);
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->once()
            ->with('0000000000000001', '0000000000000002', 1)
            ->andReturn([$this->row(2, 'B', 'PR', 1, '2121', '0000000000000002')]);
        $this->repository->shouldReceive('saveCheckpoint')->with('0000000000000001')->once();
        $this->repository->shouldReceive('saveCheckpoint')->with('0000000000000002')->once();
        $this->repository->shouldReceive('emailsByEmployeeIds')->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_bootstrap_does_not_mail_history(): void
    {
        $this->repository->shouldReceive('getCheckpoint')->once()->andReturn(null);
        $this->repository->shouldReceive('currentRowVersion')->once()->andReturn('00000000000ABCDE');
        $this->repository->shouldReceive('saveCheckpoint')->once()->with('00000000000ABCDE');
        $this->repository->shouldNotReceive('listPrDocsAfterRowVersion');
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_bounded_execution_stops_after_max_batches(): void
    {
        config([
            'services.pr_document.scan_batch_size' => 1,
            'services.pr_document.scan_max_batches' => 1,
        ]);
        $this->repository->shouldReceive('getCheckpoint')->andReturn('0000000000000000');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('0000000000000050');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->once()
            ->with('0000000000000000', '0000000000000050', 1)
            ->andReturn([$this->row(1, 'A', 'PR', 1, '2121', '0000000000000001')]);
        $this->repository->shouldReceive('saveCheckpoint')->once()->with('0000000000000001');
        $this->repository->shouldReceive('emailsByEmployeeIds')->andReturn(['2121' => 'a@company.com']);
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_multiple_prs_in_one_batch_lookup_employees_once(): void
    {
        $this->stubCursor('0000000000000000', '0000000000000003', [
            $this->row(1, 'DOC-1', 'PR', 4, '2121', '0000000000000001', '10'),
            $this->row(2, 'DOC-2', 'PR', 4, '667961', '0000000000000002', '11'),
        ]);
        $this->repository->shouldReceive('emailsByEmployeeIds')->once()->withArgs(function (array $ids): bool {
            sort($ids);

            return $ids === ['10', '11', '2121', '667961'];
        })->andReturn([
            '2121' => 'a@company.com',
            '667961' => 'b@company.com',
            '10' => 'c@company.com',
            '11' => 'd@company.com',
        ]);
        $this->repository->shouldReceive('firstOrCreate')->twice()->andReturn(['is_sent_mail' => false]);
        $this->mail->shouldReceive('queue')->twice();

        $this->assertSame(2, $this->service->processPending());
    }

    public function test_high_watermark_does_not_read_beyond_current_dbts(): void
    {
        $this->repository->shouldReceive('getCheckpoint')->andReturn('0000000000000001');
        $this->repository->shouldReceive('currentRowVersion')->andReturn('0000000000000005');
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->once()
            ->with('0000000000000001', '0000000000000005', 500)
            ->andReturn([]);
        $this->repository->shouldReceive('saveCheckpoint')->once()->with('0000000000000005');
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
        $this->mail->shouldNotReceive('queue');

        $this->assertSame(0, $this->service->processPending());
    }

    public function test_schedule_is_every_five_seconds_without_overlapping(): void
    {
        $source = (string) file_get_contents(base_path('routes/console.php'));

        $this->assertStringContainsString("Schedule::command('pr-document:dispatch-mail')", $source);
        $this->assertStringContainsString('->everyFiveSeconds()', $source);
        $this->assertStringContainsString('->withoutOverlapping(2)', $source);
        $this->assertStringNotContainsString('everyFifteenMinutes', $source);
    }

    /**
     * @param  list<array<string, mixed>>  $docs
     */
    private function stubCursor(string $last, string $high, array $docs): void
    {
        $this->repository->shouldReceive('getCheckpoint')->andReturn($last);
        $this->repository->shouldReceive('currentRowVersion')->andReturn($high);
        $this->repository->shouldReceive('listPrDocsAfterRowVersion')->andReturn($docs);
        $this->repository->shouldReceive('saveCheckpoint')->zeroOrMoreTimes();
        $this->repository->shouldReceive('listUnsentBizDocIds')->andReturn([]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        int $id,
        string $biz,
        string $code,
        int $status,
        string $pur,
        string $rowVersion,
        ?string $employeeId = null,
    ): array {
        return [
            'id' => $id,
            'biz_doc_id' => $biz,
            'doc_no' => $biz,
            'doc_code' => $code,
            'doc_status' => $status,
            'pur_employee_id' => $pur,
            'employee_id' => $employeeId,
            'row_version' => $rowVersion,
        ];
    }
}
