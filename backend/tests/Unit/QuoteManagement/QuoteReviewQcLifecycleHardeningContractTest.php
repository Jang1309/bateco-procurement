<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\InternalQuoteAccessService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationReviewService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contract tests for residual QC lifecycle hardening (3-phase + notify + ops).
 */
class QuoteReviewQcLifecycleHardeningContractTest extends TestCase
{
    public function test_qc_doc_status_lifecycle_submit_l1_l2(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $request = $this->source(QuotationRequestService::class);

        $this->assertStringContainsString("'DocStatus' => 1", $request);
        $this->assertStringNotContainsString('App must never set QC DocStatus=4', $request);
        $this->assertStringContainsString('transitionSupplierSelectionDocStatus($qcBizDocId, 1, 2)', $review);
        $this->assertStringContainsString('transitionSupplierSelectionDocStatus($qcBizDocId, 2, 4)', $review);
        $this->assertStringContainsString('assertQcContentMatchesReview', $review);
        $this->assertStringNotContainsString('app_must_never_set_qc_4', $review);
    }

    public function test_l2_reject_keeps_doc_status_two_and_l1_keeps_status(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $l2 = $this->methodBody($review, 'rejectLevelTwo');
        $this->assertStringNotContainsString('transitionSupplierSelectionDocStatus', $l2);
        $this->assertStringContainsString('recordApprovalEvent', $l2);
        $this->assertStringContainsString('SLUG_REJECTED', $l2);
        $this->assertStringContainsString('ensureRfqPendingEvaluation', $l2);

        $l1 = $this->methodBody($review, 'rejectLevelOne');
        $this->assertStringContainsString('recordApprovalEvent', $l1);
        $this->assertStringNotContainsString('transitionSupplierSelectionDocStatus', $l1);
    }

    public function test_exclusive_submit_and_selection_revision_guard(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $submit = $this->methodBody($review, 'submit');
        $this->assertStringContainsString('OP_SUBMIT', $submit);
        $this->assertStringContainsString('frozen_selection_revision', $submit);
        $this->assertStringContainsString('selection_revision', $submit);

        $update = $this->methodBody($review, 'updateSelections');
        $this->assertStringContainsString('assertNoActiveSubmit', $update);
        $this->assertStringContainsString('selection_revision', $update);

        $finalize = $this->methodBody($review, 'finalizeSubmitFromOutbox');
        $this->assertStringContainsString('selection_revision_mismatch', $finalize);
    }

    public function test_exclusive_approval_blocks_cross_actor_reuse(): void
    {
        $l1 = $this->methodBody($this->source(QuotationReviewService::class), 'approveLevelOne');
        $this->assertStringContainsString('val_approval_in_progress', $l1);
        $this->assertStringContainsString('assertNoActiveApproval', $l1);
        $this->assertStringContainsString('OP_APPROVAL', $l1);
    }

    public function test_multi_pr_l2_uses_approve_not_approve_l2(): void
    {
        $access = $this->source(InternalQuoteAccessService::class);
        $this->assertStringNotContainsString('FN_APPROVE_L2', $access);
        $this->assertStringNotContainsString('canApproveL2MultiPr', $access);
        $this->assertStringNotContainsString('APPROVE_L2', $access);

        $final = $this->methodBody($access, 'canFinalApproveQc');
        $this->assertStringContainsString('return $this->canApproveReview($user, $header);', $final);
        $this->assertStringContainsString('$actorEmployeeId > 0 && $actorEmployeeId === $employeeId2', $final);
    }

    public function test_l1_and_permission_catalog_use_approve_only(): void
    {
        $access = $this->source(InternalQuoteAccessService::class);
        $this->assertStringContainsString('FN_APPROVE', $this->methodBody($access, 'canApproveReview'));
        $perms = $this->methodBody($access, 'buildReviewPermissions');
        $this->assertStringContainsString('canApproveReview', $perms);
        $this->assertStringContainsString('can_approve_level1', $perms);
        $this->assertStringContainsString('can_approve_level2', $perms);

        $auth = file_get_contents(dirname(__DIR__, 3).'/config/auth.php');
        $this->assertNotFalse($auth);
        $this->assertStringContainsString("'FN_APPROVE' => 'APPROVE'", $auth);
        $this->assertStringNotContainsString('FN_APPROVE_L2', $auth);
        $this->assertStringNotContainsString('FN_QC_SYNC_RESOLVE', $auth);

        $seeder = file_get_contents(dirname(__DIR__, 3).'/database/seeders/AuthorizationSeeder.php');
        $this->assertNotFalse($seeder);
        $this->assertStringNotContainsString("FN_APPROVE_L2", $seeder);
        $this->assertStringNotContainsString('FN_QC_SYNC_RESOLVE', $seeder);
        $this->assertStringContainsString("'APPROVE_L2', 'QC_SYNC_RESOLVE'", $seeder);
    }

    public function test_sod_blocks_same_l1_l2_actor(): void
    {
        $l2 = $this->methodBody($this->source(QuotationReviewService::class), 'approveLevelTwo');
        $this->assertStringContainsString('val_sod_same_actor', $l2);
        $this->assertStringContainsString('quotation_review_approval_events', $l2);
    }

    public function test_bravo_fail_closed_and_outbox_cas_helpers_exist(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('qc_bravo_unavailable', $review);
        $this->assertStringContainsString('val_bravo_unavailable', $review);

        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString("where('generation', \$expectedGeneration)", $outbox);
        $this->assertStringContainsString('STATUS_NEEDS_OPS', $outbox);
        $this->assertStringNotContainsString('STATUS_RESOLVED', $outbox);
        $this->assertStringContainsString('OP_CANCEL', $outbox);
    }

    public function test_submit_three_phase_commits_outbox_before_bravo(): void
    {
        $submit = $this->methodBody($this->source(QuotationReviewService::class), 'submit');
        $this->assertStringContainsString('Phase A', $submit);
        $this->assertStringContainsString('Phase B', $submit);
        $this->assertStringContainsString('STATUS_PENDING', $submit);
        $this->assertStringContainsString('syncSupplierSelectionDocForSubmit', $submit);
        $this->assertStringContainsString('finalizeSubmitFromOutbox', $submit);
        $this->assertStringContainsString('val_qc_canonical_missing', $submit);
        $this->assertStringContainsString('resolveLegacyQcByExactRowIdPriceSet', $submit);

        // Bravo call must not sit inside the first local TX that only enqueues intent.
        $phaseAEnd = strpos($submit, 'Phase B');
        $this->assertNotFalse($phaseAEnd);
        $phaseA = substr($submit, 0, $phaseAEnd);
        $this->assertStringContainsString('STATUS_PENDING', $phaseA);
        $this->assertStringNotContainsString('syncSupplierSelectionDocForSubmit', $phaseA);
    }

    public function test_l1_intent_commits_before_bravo_and_reconcile_conflict_without_intent(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $l1 = $this->methodBody($review, 'approveLevelOne');
        $this->assertStringContainsString("'intent_status' => 'pending'", $l1);
        $this->assertStringContainsString('STATUS_PENDING', $l1);
        $this->assertStringContainsString('Phase A', $l1);
        $this->assertStringContainsString('Phase B', $l1);
        $this->assertStringContainsString('ensureLevelOneApprovedNotification', $l1);

        $phaseAEnd = strpos($l1, 'Phase B');
        $this->assertNotFalse($phaseAEnd);
        $phaseA = substr($l1, 0, $phaseAEnd);
        $this->assertStringContainsString("'intent_status' => 'pending'", $phaseA);
        $this->assertStringNotContainsString('transitionSupplierSelectionDocStatus', $phaseA);

        $approve = $this->methodBody($review, 'approve');
        $this->assertStringNotContainsString('return DB::transaction(function () use ($id): array {', $approve);

        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('qc_at_target_without_durable_l1_intent', $outbox);
        $this->assertStringContainsString('completeApprovalIntentFromOutbox', $outbox);
        $this->assertStringNotContainsString(
            "DB::table('quotation_review_approval_events')->insert([",
            $this->methodBody($outbox, 'completeApprovalIntentFromOutbox')
        );
    }

    public function test_idempotent_notify_and_multi_pr_approve_fanout(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('ensureLevelOneApprovedNotification', $review);
        $this->assertStringContainsString('notified_at', $review);
        $this->assertStringContainsString('dispatchLevelOneApprovedNotifications', $review);
        $this->assertStringContainsString('userIdsWithApprove', $review);
        $this->assertStringContainsString('FN_APPROVE', $review);
        $this->assertStringNotContainsString('FN_APPROVE_L2', $review);
        $this->assertStringNotContainsString('userIdsWithApproveL2', $review);
        $this->assertStringContainsString('EVENT_L1_APPROVED', $review);

        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('dispatchMissingL1Notifications', $outbox);
        $this->assertStringContainsString('finalizeRejectLevelTwoFromOutbox', $outbox);
    }

    public function test_l2_fingerprint_toctou_and_snapshot_canonicalize(): void
    {
        $l2 = $this->methodBody($this->source(QuotationReviewService::class), 'approveLevelTwo');
        $this->assertStringContainsString('computeQcContentFingerprint', $l2);
        $this->assertStringContainsString('val_qc_content_mismatch', $l2);
        $this->assertStringContainsString('val_l1_round_missing', $l2);
        $this->assertStringContainsString('submission_generation', $l2);

        $request = $this->source(QuotationRequestService::class);
        $this->assertStringContainsString('readCanonicalQcContent', $request);
        $this->assertStringContainsString('normalizeMoney', $request);
        $this->assertStringContainsString('moneyEquals', $request);
        $this->assertStringContainsString('content_fingerprint', $request);
        $this->assertStringContainsString('duplicate_row_ids', $request);
    }

    public function test_needs_ops_is_internal_terminal_without_resolve_permission(): void
    {
        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString("STATUS_NEEDS_OPS = 'needs_ops'", $outbox);
        $this->assertStringNotContainsString('STATUS_RESOLVED', $outbox);
        $this->assertStringNotContainsString('resolveNeedsOps', $outbox);
        $this->assertStringNotContainsString('QC_SYNC_RESOLVE', $outbox);

        $this->assertFileDoesNotExist(dirname(__DIR__, 3).'/app/Console/Commands/ResolveQuoteReviewQcNeedsOps.php');

        $markNeedsOps = $this->methodBody($outbox, 'markNeedsOps');
        $this->assertStringContainsString('releaseReviewOpOwnedByOutbox', $markNeedsOps);

        $reconcile = $this->methodBody($outbox, 'reconcile');
        $this->assertStringContainsString('STATUS_PENDING', $reconcile);
        $this->assertStringContainsString('STATUS_FAILED', $reconcile);
        $this->assertStringNotContainsString('STATUS_NEEDS_OPS', $reconcile);

        $cancel = $this->methodBody($this->source(QuotationReviewService::class), 'cancel');
        $this->assertStringContainsString('OP_CANCEL', $cancel);
        $this->assertStringContainsString('STATUS_NEEDS_OPS', $cancel);
        $this->assertStringNotContainsString('setSupplierSelectionDocStatus', $cancel);
        $this->assertStringNotContainsString(', 4)', $cancel);
    }

    public function test_cancel_with_qc_enqueues_needs_ops(): void
    {
        $cancel = $this->methodBody($this->source(QuotationReviewService::class), 'cancel');
        $this->assertStringContainsString('OP_CANCEL', $cancel);
        $this->assertStringContainsString('STATUS_NEEDS_OPS', $cancel);
        $this->assertStringContainsString('active_op_token', $cancel);
        $this->assertStringContainsString('->clear(', $cancel);
    }

    public function test_active_op_token_fencing_on_finalize_and_clear(): void
    {
        $review = $this->source(QuotationReviewService::class);
        $op = $this->source(QuotationReviewService::class);

        $finalize = $this->methodBody($review, 'finalizeSubmitFromOutbox');
        $this->assertStringContainsString('ownsToken', $finalize);
        $this->assertStringContainsString('expectedOpToken', $finalize);
        $this->assertStringContainsString("where('active_op_token', \$token)", $finalize);
        $this->assertStringContainsString("->clear(\$reviewId, \$token)", $finalize);
        $this->assertStringNotContainsString("'active_op' => null", $finalize);

        $b2 = $this->methodBody($review, 'submit');
        $this->assertStringContainsString('Phase B2', $b2);
        $this->assertStringContainsString('ownsToken', $b2);
        $this->assertStringContainsString("where('active_op_token', \$opToken)", $b2);

        $l1 = $this->methodBody($review, 'approveLevelOne');
        $this->assertStringContainsString('ownsToken', $l1);
        $this->assertStringContainsString('->clear($id, $opToken)', $l1);

        $l2Reject = $this->methodBody($review, 'finalizeRejectLevelTwoFromOutbox');
        $this->assertStringContainsString('ownsToken', $l2Reject);
        $this->assertStringContainsString("where('active_op_token', \$token)", $l2Reject);

        $l2Approve = $this->methodBody($review, 'approveLevelTwo');
        $this->assertStringContainsString('transitionSupplierSelectionDocStatus($qcBizDocId, 2, 4)', $l2Approve);
        $this->assertStringContainsString('finalizeApproveLevelTwoFromOutbox', $l2Approve);

        $l2Finalize = $this->methodBody($review, 'finalizeApproveLevelTwoFromOutbox');
        $this->assertStringContainsString('ownsToken', $l2Finalize);
        $this->assertStringContainsString('->clear($reviewId, $token)', $l2Finalize);

        $clear = $this->methodBody($op, 'clear');
        $this->assertStringContainsString("where('active_op_token', \$expectedToken)", $clear);
        $this->assertStringContainsString('quote_review_op_clear_token_miss', $clear);

        $claim = $this->methodBody($op, 'claim');
        $this->assertStringContainsString('hasActiveSubmitOutbox', $claim);
        $this->assertStringContainsString('hasActiveApprovalOutbox', $claim);
        $this->assertStringContainsString('val_submit_in_progress', $claim);
    }

    public function test_bravo_timeout_bounded_below_stale_lease(): void
    {
        $op = $this->source(QuotationReviewService::class);
        $effective = $this->methodBody($op, 'effectiveStaleSeconds');
        $this->assertStringContainsString('bravo_query_timeout_seconds', $effective);
        $this->assertStringContainsString('operation_stale_buffer_seconds', $effective);
        $this->assertStringContainsString('max($configured, $bravoTimeout + $buffer)', $effective);

        $db = file_get_contents(dirname(__DIR__, 3).'/config/database.php');
        $this->assertNotFalse($db);
        $this->assertStringContainsString('SQLSRV_ATTR_QUERY_TIMEOUT', $db);
        $this->assertStringContainsString('=> 120', $db);
        $this->assertStringNotContainsString('BRAVO_QUERY_TIMEOUT_SECONDS', $db);

        $cfg = file_get_contents(dirname(__DIR__, 3).'/config/services.php');
        $this->assertNotFalse($cfg);
        $this->assertStringContainsString('bravo_query_timeout_seconds', $cfg);
        $this->assertStringContainsString('operation_stale_buffer_seconds', $cfg);
    }

    public function test_save_selections_serialized_under_lock_against_submit(): void
    {
        $update = $this->methodBody($this->source(QuotationReviewService::class), 'updateSelections');
        $this->assertStringContainsString('lockForUpdate', $update);
        $this->assertStringContainsString('assertNoActiveSubmit', $update);
        $this->assertStringContainsString('selection_revision', $update);

        $assert = $this->methodBody(
            $this->source(QuotationReviewService::class),
            'assertNoActiveSubmit'
        );
        $this->assertStringContainsString('hasActiveSubmitOutbox', $assert);
        $this->assertStringContainsString('val_selection_locked', $assert);
    }

    public function test_crash_before_b2_reconcile_exact_set_no_second_qc(): void
    {
        $outbox = $this->source(QuotationReviewService::class);
        $reconcile = $this->methodBody($outbox, 'reconcileSubmit');
        $this->assertStringContainsString('resolveLegacyQcByExactRowIdPriceSet', $reconcile);
        $this->assertStringContainsString("legacy['status'] === 'exact'", $reconcile);
        $this->assertStringContainsString("legacy['status'] === 'ambiguous'", $reconcile);
        $this->assertStringContainsString('submit_qc_exact_set_ambiguous', $reconcile);
        $this->assertStringContainsString('submit_qc_id_unknown_awaiting_bind', $reconcile);
        $this->assertStringContainsString('finalizeSubmitFromOutbox', $reconcile);
        $this->assertStringContainsString('op_token', $reconcile);
        $this->assertStringContainsString('never newest-wins', $reconcile);

        $opClaim = $this->methodBody(
            $this->source(QuotationReviewService::class),
            'claim'
        );
        $this->assertStringContainsString('hasActiveSubmitOutbox', $opClaim);
        $this->assertStringContainsString('val_submit_in_progress', $opClaim);
    }

    public function test_notification_two_crash_windows_acquire_or_resume(): void
    {
        $notify = $this->source(QuotationReviewService::class);
        $acquire = $this->methodBody($notify, 'acquireOrResume');
        $this->assertStringContainsString('dispatched_at', $acquire);
        $this->assertStringContainsString("'dispatch'", $acquire);
        $this->assertStringContainsString("'skip'", $acquire);
        $this->assertStringContainsString('quotation_review_notification_keys', $acquire);

        $ensure = $this->methodBody($this->source(QuotationReviewService::class), 'ensureLevelOneApprovedNotification');
        $this->assertStringContainsString('acquireOrResume', $ensure);
        $this->assertStringContainsString("=== 'dispatch'", $ensure);
        $this->assertStringContainsString('markDispatched', $ensure);
        $this->assertStringContainsString('notified_at', $ensure);
        $this->assertStringContainsString('EVENT_L1_APPROVED', $ensure);
        $this->assertStringContainsString('userIdsWithApprove', $this->source(QuotationReviewService::class));
        $this->assertStringNotContainsString('userIdsWithApproveL2', $this->source(QuotationReviewService::class));
    }

    public function test_needs_ops_terminal_catalog_without_resolved(): void
    {
        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringNotContainsString("STATUS_RESOLVED", $outbox);
        $this->assertStringContainsString("STATUS_PENDING = 'pending'", $outbox);
        $this->assertStringContainsString("STATUS_FAILED = 'failed'", $outbox);
        $this->assertStringContainsString("STATUS_SYNCED = 'synced'", $outbox);
        $this->assertStringContainsString("STATUS_CONFLICT = 'conflict'", $outbox);
        $this->assertStringContainsString("STATUS_NEEDS_OPS = 'needs_ops'", $outbox);
        $this->assertStringContainsString("STATUS_SUPERSEDED = 'superseded'", $outbox);

        $reconcile = $this->methodBody($outbox, 'reconcile');
        $this->assertStringContainsString('STATUS_PENDING', $reconcile);
        $this->assertStringContainsString('STATUS_FAILED', $reconcile);
        $this->assertStringNotContainsString('STATUS_NEEDS_OPS', $reconcile);

        $alert = $this->methodBody($outbox, 'alertOverdueNeedsOps');
        $this->assertStringContainsString('STATUS_NEEDS_OPS', $alert);
    }

    public function test_terminal_outbox_releases_active_op_token_fenced(): void
    {
        $outbox = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('releaseReviewOpOwnedByOutbox', $outbox);

        foreach (['markSynced', 'markConflict', 'markSuperseded', 'markNeedsOps', 'markFailedKeepActive'] as $method) {
            $body = $this->methodBody($outbox, $method);
            $this->assertStringContainsString('releaseReviewOpOwnedByOutbox', $body, $method.' must release mutex');
        }

        $release = $this->methodBody($outbox, 'releaseReviewOpOwnedByOutbox');
        $this->assertStringContainsString('op_token', $release);
        $this->assertStringContainsString('clear', $release);
        $this->assertStringContainsString('->clear($reviewId, $token)', $release);
        $this->assertStringContainsString('active_op_outbox_id', $release);

        $op = $this->source(QuotationReviewService::class);
        $activeSubmit = $this->methodBody($op, 'hasActiveSubmitOutbox');
        $this->assertStringContainsString('STATUS_PENDING', $activeSubmit);
        $this->assertStringContainsString('STATUS_FAILED', $activeSubmit);
        $this->assertStringNotContainsString('STATUS_CONFLICT', $activeSubmit);
        $claim = $this->methodBody($op, 'claim');
        $this->assertStringContainsString('hasActiveSubmitOutbox', $claim);
        $this->assertStringNotContainsString('STATUS_CONFLICT', $claim);
    }

    public function test_dispatched_at_means_enqueue_and_mail_job_can_release(): void
    {
        $notify = $this->source(QuotationReviewService::class);
        $this->assertStringContainsString('successfully enqueued', $notify);
        $this->assertStringContainsString('releaseAfterMailJobFailed', $notify);
        $release = $this->methodBody($notify, 'releaseAfterMailJobFailed');
        $this->assertStringContainsString("'dispatched_at' => null", $release);
        $this->assertStringContainsString('notified_at', $release);

        $job = file_get_contents(dirname(__DIR__, 3).'/app/Jobs/SendMailNotificationJob.php');
        $this->assertNotFalse($job);
        $this->assertStringContainsString('public int $tries = 3', $job);
        $this->assertStringContainsString('quote_review_notification_key', $job);
        $this->assertStringContainsString('releaseAfterMailJobFailed', $job);

        $l1 = $this->methodBody($this->source(QuotationReviewService::class), 'dispatchLevelOneApprovedNotifications');
        $this->assertStringContainsString('quote_review_notification_key', $l1);
        $this->assertStringContainsString('quotation_review_approval_event_id', $l1);
    }

    public function test_money_normalization_treats_scale_equivalents_equal(): void
    {
        $ref = new ReflectionClass(QuotationRequestService::class);
        $service = $ref->newInstanceWithoutConstructor();
        $this->assertTrue($service->moneyEquals(100, '100.000000'));
        $this->assertTrue($service->moneyEquals('100.00', 100.0));
        $this->assertSame(100.0, $service->normalizeMoney('100.000000'));
        $this->assertFalse($service->moneyEquals(100, 100.01));
    }

    /**
     * @param  class-string  $class
     */
    private function source(string $class): string
    {
        $path = (new ReflectionClass($class))->getFileName();
        $this->assertNotFalse($path);
        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function methodBody(string $source, string $method): string
    {
        if (! preg_match('/function\s+'.preg_quote($method, '/').'\s*\(/', $source, $m, PREG_OFFSET_CAPTURE)) {
            $this->fail("Method {$method} not found");
        }
        $start = $m[0][1];
        $brace = strpos($source, '{', $start);
        $this->assertNotFalse($brace);
        $depth = 0;
        $len = strlen($source);
        for ($i = $brace; $i < $len; $i++) {
            $ch = $source[$i];
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($source, $brace, $i - $brace + 1);
                }
            }
        }
        $this->fail("Unbalanced braces for {$method}");
    }
}
