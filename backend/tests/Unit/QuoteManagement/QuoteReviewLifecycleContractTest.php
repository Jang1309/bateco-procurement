<?php

namespace Tests\Unit\QuoteManagement;

use App\Jobs\SendMailNotificationJob;
use App\Repositories\QuoteManagement\QuotationReviewRepository;
use App\Services\QuoteManagement\QuoteDeadlineMailService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationReviewService;
use App\Services\QuoteManagement\QuotationService;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for RFQ → Review gaps and concurrency/mail hardening.
 */
class QuoteReviewLifecycleContractTest extends TestCase
{
    public function test_create_review_requires_pending_evaluation_not_completed(): void
    {
        $source = $this->source(QuotationReviewService::class);
        $body = $this->methodBody($source, 'create');
        $this->assertStringContainsString('SLUG_PENDING_EVALUATION', $body);
        $this->assertStringNotContainsString('SLUG_COMPLETED', $body);
        $this->assertStringContainsString('hasRespondedCandidate', $body);
        $this->assertStringContainsString('lockForUpdate()', $body);
        $this->assertStringContainsString('activeReviewExistsForRequest', $body);
        $txPos = strpos($body, "connection('procurement')->transaction");
        $lockPos = strpos($body, 'lockForUpdate()');
        $activeInTxPos = strpos($body, 'activeReviewExistsForRequest', $txPos !== false ? $txPos : 0);
        $this->assertNotFalse($txPos);
        $this->assertNotFalse($lockPos);
        $this->assertNotFalse($activeInTxPos);
        $this->assertGreaterThan($txPos, $lockPos, 'RFQ lockForUpdate must run inside create TX');
        $this->assertGreaterThan($txPos, $activeInTxPos, 'active review check must run inside create TX');
    }

    public function test_eligible_rfqs_use_pending_evaluation_and_responded_items(): void
    {
        $source = $this->source(QuotationReviewRepository::class);
        $list = $this->methodBody($source, 'listEligibleRfqs');
        $this->assertStringContainsString('SLUG_PENDING_EVALUATION', $list);
        $this->assertStringContainsString('SLUG_RESPONDED', $list);
        $fetch = $this->methodBody($source, 'fetchRespondedQuotationItemsForRequestItem');
        $this->assertStringContainsString('SLUG_RESPONDED', $fetch);
    }

    public function test_approve_completes_rfq_reject_keeps_pending_evaluation_and_reuses_review(): void
    {
        $source = $this->source(QuotationReviewService::class);
        $approveL2 = $this->methodBody($source, 'approveLevelTwo');
        $this->assertStringContainsString('finalizeApproveLevelTwoFromOutbox', $approveL2);
        $finalizeL2 = $this->methodBody($source, 'finalizeApproveLevelTwoFromOutbox');
        $this->assertStringContainsString('finalizeRequestCompletionPublic', $finalizeL2);

        $rejectL1 = $this->methodBody($source, 'rejectLevelOne');
        $this->assertStringContainsString('ensureRfqPendingEvaluation', $rejectL1);
        $this->assertStringContainsString('SLUG_REJECTED', $rejectL1);
        $ensureRfq = $this->methodBody($source, 'ensureRfqPendingEvaluation');
        $this->assertStringContainsString('SLUG_PENDING_EVALUATION', $ensureRfq);

        $submit = $this->methodBody($source, 'submit');
        $this->assertStringContainsString('SLUG_REJECTED', $submit);
        $this->assertStringContainsString('assertRfqAllowsReviewSubmit', $submit);
    }

    public function test_cancel_rfq_blocked_by_submitted_or_approved_review(): void
    {
        $source = $this->source(QuotationRequestService::class);
        $this->assertStringContainsString('assertRfqCancelAllowedAgainstReviews', $source);
        $this->assertStringContainsString('val_cancel_blocked_by_review', $source);
        $this->assertStringContainsString('cancelDraftLikeReviewsForRequest', $source);
        $this->assertStringContainsString('SLUG_PENDING_APPROVAL', $this->methodBody($source, 'assertRfqCancelAllowedAgainstReviews'));
        $this->assertStringContainsString('SLUG_APPROVED', $this->methodBody($source, 'assertRfqCancelAllowedAgainstReviews'));
    }

    public function test_return_blocked_when_rfq_expired(): void
    {
        $source = $this->source(QuotationService::class);
        $body = $this->methodBody($source, 'returnQuotationToSupplier');
        $this->assertStringContainsString('assertBuyerQuotationRfqNotExpired', $body);
        $this->assertStringContainsString('assertNoActiveReviewBlockingBuyerMutation', $body);
        $this->assertStringContainsString('lockRfqAndAssertNoActiveReview', $body);
        $this->assertStringContainsString('lockForUpdate()', $body);
    }

    public function test_cancel_quotation_blocked_when_active_review(): void
    {
        $source = $this->source(QuotationService::class);
        $cancelItems = $this->methodBody($source, 'cancelQuotationItemsByIds');
        $cancelQuotation = $this->methodBody($source, 'cancelQuotationById');
        $this->assertStringContainsString('assertNoActiveReviewBlockingBuyerMutation', $cancelItems);
        $this->assertStringContainsString('lockRfqAndAssertNoActiveReview', $cancelItems);
        $this->assertStringContainsString('assertNoActiveReviewBlockingBuyerMutation', $cancelQuotation);
        $this->assertStringContainsString('lockRfqAndAssertNoActiveReview', $cancelQuotation);

        $request = $this->source(QuotationRequestService::class);
        $this->assertStringContainsString('val_mutation_blocked_by_active_review', $request);
        $this->assertStringContainsString('ACTIVE_REVIEW_STATUS_SLUGS', $this->methodBody($request, 'cancelActiveReviewsForRequest'));
        $this->assertStringContainsString('lockRfqAndAssertNoActiveReview', $this->methodBody($request, 'cancelRequestItemCore'));
        $this->assertStringContainsString('SLUG_PENDING_APPROVAL', $this->source(\App\Repositories\QuoteManagement\QuotationReviewRepository::class));

        $lockHelper = $this->methodBody($request, 'lockRfqAndAssertNoActiveReview');
        $this->assertStringContainsString('lockForUpdate()', $lockHelper);
        $this->assertStringContainsString('assertNoActiveReviewBlockingBuyerMutation', $lockHelper);
    }

    public function test_respond_lock_order_is_rfq_then_quotation(): void
    {
        $source = $this->source(QuotationService::class);
        $body = $this->methodBody($source, 'respondToQuotation');
        $rfqPos = strpos($body, "quotation_requests')\n                ->where('id', \$requestIdForLock)\n                ->lockForUpdate()");
        if ($rfqPos === false) {
            $rfqPos = strpos($body, 'requestIdForLock');
        }
        $qPos = strpos($body, "quotations')\n                ->join('quotation_requests'");
        if ($qPos === false) {
            $qPos = strpos($body, "->lockForUpdate()\n                ->first();\n            abort_if(\$quotation === null");
        }
        $this->assertNotFalse($rfqPos);
        $this->assertNotFalse($qPos);
        $this->assertLessThan($qPos, $rfqPos, 'RFQ must be locked before quotation');
        $this->assertStringContainsString('Lock order chuẩn: RFQ → quotation', $body);
    }

    public function test_mail_slot_has_claimed_queued_sent_failed_lifecycle(): void
    {
        $audit = $this->source(QuoteDeadlineMailService::class);
        $this->assertStringContainsString('MAIL_STATUS_CLAIMED', $audit);
        $this->assertStringContainsString('MAIL_STATUS_QUEUED', $audit);
        $this->assertStringContainsString('MAIL_STATUS_SENT', $audit);
        $this->assertStringContainsString('MAIL_STATUS_FAILED', $audit);
        $this->assertStringContainsString('MAIL_STALE_SECONDS', $audit);
        $this->assertStringContainsString('mailStaleSeconds', $audit);
        $this->assertStringContainsString('isStaleClaimOrQueued', $audit);
        $this->assertStringContainsString('markMailQueued', $audit);
        $this->assertStringContainsString('markMailFailed', $audit);
        $claim = $this->methodBody($audit, 'claimMailSlot');
        $this->assertStringContainsString('MAIL_STATUS_FAILED', $claim);
        $this->assertStringContainsString('isStaleClaimOrQueued', $claim);
        $this->assertStringContainsString('MAIL_STATUS_SENT', $claim);

        $mail = $this->source(QuoteDeadlineMailService::class);
        $this->assertStringContainsString('markMailQueued', $mail);
        $this->assertStringContainsString('markMailFailed', $mail);
        $this->assertStringContainsString('mail_log_id', $mail);

        $job = $this->source(SendMailNotificationJob::class);
        $this->assertStringContainsString('markMailSent', $job);
        $this->assertStringContainsString('markMailFailed', $job);
    }

    public function test_estimated_date_update_fails_closed_when_bravo_fails(): void
    {
        $source = $this->source(QuotationService::class);
        $body = $this->methodBody($source, 'updateQuotationItemInsideTransaction');
        $this->assertStringContainsString('val_bravo_update_failed', $body);
        $this->assertStringContainsString('val_bravo_row_missing', $body);
        $this->assertStringContainsString('createEstimatedDateSyncOutbox', $body);
        $this->assertStringContainsString('markEstimatedDateSyncSynced', $body);
        $this->assertStringContainsString('$oldEstimated === $targetEstimated', $body);
        $this->assertStringContainsString('verified !== $targetEstimated', $body);
        $this->assertStringContainsString('pending_audit', $body);
    }

    public function test_stale_mail_and_bravo_reconcile_helpers_exist(): void
    {
        $audit = $this->source(QuoteDeadlineMailService::class);
        $this->assertStringContainsString('function isStaleClaimOrQueued', $audit);
        $this->assertStringContainsString('function reconcilePendingEstimatedDateAudits', $audit);
        $this->assertStringContainsString('BRAVO_SYNC_PENDING_AUDIT', $audit);
        $this->assertStringContainsString('BRAVO_SYNC_CONFLICT', $audit);
        $this->assertStringContainsString('resolveEstimatedDateReconcileOutcome', $audit);
        $this->assertStringContainsString('readBravoEstimatedQuotationDate', $audit);

        $has = $this->methodBody($audit, 'hasMailSlot');
        $this->assertStringContainsString('isStaleClaimOrQueued', $has);

        $reconcile = $this->methodBody($audit, 'reconcilePendingEstimatedDateAudits');
        $this->assertStringContainsString('resolveEstimatedDateReconcileOutcome', $reconcile);
        $this->assertStringContainsString('markEstimatedDateSyncConflict', $reconcile);
    }

    public function test_only_create_path_inserts_quotation_reviews_under_rfq_lock(): void
    {
        $reviewService = $this->source(QuotationReviewService::class);
        $create = $this->methodBody($reviewService, 'create');
        $this->assertSame(1, substr_count($create, "table('quotation_reviews')->insertGetId"));
        $this->assertStringContainsString('lockForUpdate()', $create);

        // No other service/repository should insert into quotation_reviews.
        $repo = $this->source(QuotationReviewRepository::class);
        $this->assertStringNotContainsString("table('quotation_reviews')->insert", $repo);
        $this->assertStringNotContainsString('insertGetId', $repo);

        $requestService = $this->source(QuotationRequestService::class);
        $this->assertStringNotContainsString("table('quotation_reviews')->insert", $requestService);
    }

    public function test_force_complete_requires_dedicated_permission(): void
    {
        $access = $this->source(\App\Services\QuoteManagement\InternalQuoteAccessService::class);
        $this->assertStringContainsString('FN_FORCE_COMPLETE', $access);
        $this->assertStringContainsString('function assertCanForceCompleteRfq', $access);

        $config = file_get_contents(dirname(__DIR__, 3).'/config/auth.php');
        $this->assertNotFalse($config);
        $this->assertStringContainsString('FN_FORCE_COMPLETE', $config);

        $seeder = file_get_contents(dirname(__DIR__, 3).'/database/seeders/AuthorizationSeeder.php');
        $this->assertNotFalse($seeder);
        $this->assertStringContainsString('FN_FORCE_COMPLETE', $seeder);
        $this->assertStringContainsString('fullAccess', $this->methodBody($seeder, 'grantFunctions'));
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
