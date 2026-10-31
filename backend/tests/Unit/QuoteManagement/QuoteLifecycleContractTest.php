<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuoteDeadlineMailService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationService;
use App\Repositories\QuoteManagement\QuotationRepository;
use PHPUnit\Framework\TestCase;

/**
 * Source/contract tests for production lifecycle wiring (locks, catch-up mail, ownership).
 */
class QuoteLifecycleContractTest extends TestCase
{
    public function test_shared_can_respond_rule_is_used_in_respond_and_hydrate(): void
    {
        $quotationService = $this->source(QuotationService::class);
        $requestService = $this->source(QuotationRequestService::class);

        $this->assertStringContainsString('QuoteManagementRule::canRespondToLine(', $quotationService);
        $this->assertStringContainsString('filterRespondableUnlockedItemIds(', $quotationService);
        $this->assertStringContainsString('val_item_not_owned', $quotationService);
        $this->assertStringContainsString('lockForUpdate()', $quotationService);
        $this->assertStringContainsString('applyRfqExpiryIfDuePublic(', $quotationService);

        $this->assertStringContainsString('QuoteManagementRule::canRespondToLine(', $requestService);
        $this->assertStringContainsString("'can_respond' => \$canRespond", $requestService);
    }

    public function test_send_validates_estimated_against_quotation_expired(): void
    {
        $source = $this->source(QuotationRequestService::class);
        $body = $this->methodBody($source, 'assertEstimatedQuotationDatesWithinSendWindow');

        $this->assertStringContainsString('expired_date', $body);
        $this->assertStringContainsString("if (\$raw === '')", $body);
        $this->assertStringContainsString('draftQuotations', $body);
    }

    public function test_extend_does_not_cascade_rfq_to_line_dates(): void
    {
        $source = $this->source(QuotationRequestService::class);
        $body = $this->methodBody($source, 'extendRequestDeadline');

        $this->assertStringContainsString('bulkClampExpiredDateNotAfterByRequestIds', $body);
        $this->assertStringContainsString('clampEstimatedQuotationDatesNotAfterByRequestIds', $body);
        $this->assertStringContainsString('QuoteDeadlineMailService', $body);
    }

    public function test_reduce_quotation_deadline_clamps_line_estimated_dates(): void
    {
        $source = $this->source(QuotationService::class);
        $body = $this->methodBody($source, 'extendQuotationDeadline');
        $this->assertStringContainsString('clampEstimatedQuotationDatesNotAfterForQuotation', $body);
    }

    public function test_update_item_forbids_clearing_estimated_date_after_send(): void
    {
        $source = $this->source(QuotationService::class);
        $this->assertStringContainsString('val_estimated_date_clear_forbidden', $source);
        $this->assertStringContainsString('assertQuotationNotExpiredForBuyerAction', $source);
    }

    public function test_rfq_expiry_cancels_pending_only_and_marks_no_response(): void
    {
        $source = $this->source(QuotationRequestService::class);

        $this->assertStringContainsString('PENDING_ITEM_STATUSES_FOR_EXPIRY_CANCEL', $source);
        $this->assertStringContainsString('maybeMarkNoResponseExpiredRequest', $source);
        $this->assertStringContainsString('auto_expired_no_response_reason', $source);
        $this->assertStringContainsString('BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE', $source);
        $this->assertStringContainsString('lockForUpdate()', $this->methodBody($source, 'processExpiredQuotationRequests'));
        $noResponse = $this->methodBody($source, 'maybeMarkNoResponseExpiredRequest');
        $this->assertStringContainsString('SLUG_RESPONDED', $noResponse);
        $this->assertStringNotContainsString('SLUG_NO_QUOTE', $noResponse);
        $autoComplete = $this->methodBody($source, 'maybeAutoCompleteExpiredRequest');
        $this->assertStringNotContainsString('finalizeRequestCompletion', $autoComplete);
        $this->assertStringContainsString('Review-mandatory', $autoComplete);

        $complete = $this->methodBody($source, 'completeRequestById');
        $this->assertStringContainsString('val_complete_requires_review', $complete);
        $this->assertStringContainsString('val_complete_no_quotes_use_cancel', $complete);
        $this->assertStringContainsString('forceCompleteReason', $complete);
        $this->assertStringContainsString('assertCanForceCompleteRfq', $complete);
        $this->assertStringContainsString('forceCompleteAudit', $complete);
        // Audit must not run outside the finalize TX (orphan-audit fix).
        $this->assertStringNotContainsString('logChange(', $complete);

        $finalize = $this->methodBody($source, 'finalizeRequestCompletion');
        $this->assertStringContainsString('cancelActiveReviewsForRequest', $finalize);
        $this->assertStringContainsString('lockForUpdate()', $finalize);
        $this->assertStringContainsString('logChange(', $finalize);
        $this->assertStringContainsString('force_complete', $finalize);
        $this->assertStringContainsString('forceCompleteAudit', $finalize);
        $this->assertStringContainsString("\$data['can_complete'] = false;", $this->methodBody($source, 'editData'));
        $this->assertStringContainsString('return [];', $this->methodBody($source, 'filterRequestIdsReadyToComplete'));

        $config = file_get_contents(dirname(__DIR__, 3).'/config/services.php');
        $this->assertNotFalse($config);
        $this->assertStringContainsString("'quote_management'", $config);
        $this->assertStringContainsString("'mail_stale_seconds' => 900", $config);
        $this->assertStringContainsString('qc_needs_ops', $config);
        $this->assertStringContainsString('operation_stale_seconds', $config);
        $this->assertStringContainsString('bravo_query_timeout_seconds', $config);
        $this->assertStringContainsString("'request_inquiry'", $config);
        $this->assertFileDoesNotExist(dirname(__DIR__, 3).'/config/quote_management.php');
        $this->assertFileDoesNotExist(dirname(__DIR__, 3).'/config/request_inquiry.php');
    }

    public function test_mail_soft_lock_uses_catchup_idempotent_and_recheck(): void
    {
        $source = $this->source(QuoteDeadlineMailService::class);

        $this->assertStringContainsString("whereDate('q.expired_date', '<', \$today->toDateString())", $source);
        $this->assertStringNotContainsString('subDay()->toDateString()', $source);
        $this->assertStringContainsString('releaseMailSlot(', $source);
        $this->assertStringContainsString('canRespondToLine(', $source);
        $this->assertStringContainsString('isSupplierResponseLocked(', $source);

        $audit = $this->source(QuoteDeadlineMailService::class);
        $this->assertStringContainsString('MAIL_STATUS_FAILED', $audit);
        $this->assertStringContainsString('markMailQueued', $audit);
    }

    public function test_partial_respond_totals_use_all_answered_lines(): void
    {
        $source = $this->source(QuotationRepository::class);
        $this->assertStringContainsString('computeDocumentTotalsFromAnsweredLines(', $source);
        $this->assertStringContainsString('SLUG_RESPONDED', $this->methodBody($source, 'computeDocumentTotalsFromAnsweredLines'));
    }

    public function test_process_expired_schedule_has_without_overlapping(): void
    {
        $console = file_get_contents(dirname(__DIR__, 3).'/routes/console.php');
        $this->assertNotFalse($console);
        $this->assertMatchesRegularExpression(
            "/quote-management:process-expired[\s\S]*?withoutOverlapping\(\)/",
            $console,
        );
    }

    /**
     * @param  class-string  $class
     */
    private function source(string $class): string
    {
        $path = (new \ReflectionClass($class))->getFileName();
        $this->assertNotFalse($path);
        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function methodBody(string $source, string $method): string
    {
        $needle = 'function '.$method.'(';
        $start = strpos($source, $needle);
        $this->assertNotFalse($start, $method.' not found');
        $next = strpos($source, "\n    private function ", $start + strlen($needle));
        $publicNext = strpos($source, "\n    public function ", $start + strlen($needle));
        $protectedNext = strpos($source, "\n    protected function ", $start + strlen($needle));
        $candidates = array_filter([$next, $publicNext, $protectedNext], static fn ($v) => $v !== false);
        $end = $candidates === [] ? strlen($source) : min($candidates);

        return substr($source, $start, $end - $start);
    }
}
