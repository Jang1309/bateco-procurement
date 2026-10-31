<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\InternalAuthorizationService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Internal quote access: VIEW sees all records (no data-scope).
 * Mutations still require business rules (buyer PIC / creator / status).
 *
 * QC DocStatus / EmployeeId2 are read from Bravo by the caller and passed on $header
 * as transient `qc_doc_status` / `qc_employee_id2` (not DB columns).
 * `qc_bravo_unavailable=true` ⇒ fail-closed (no approve/reject/cancel pending).
 */
class InternalQuoteAccessService
{
    public function __construct(
        private readonly InternalAuthorizationService $authorization,
        private readonly UserRepository $userRepository,
    ) {}

    public function applyOwnershipScope(
        Builder $query,
        User $user,
        string $createdByColumn,
        string $ownerColumn,
        string $tableAlias,
    ): void {
    }

    public function applyRfqScope(Builder $query, User $user, string $tableAlias = 'quotation_requests'): void
    {
    }

    public function applyReviewScope(Builder $query, User $user, string $tableAlias = 'quotation_reviews'): void
    {
    }

    public function canAccessOwnership(User $user, int $createdByUserId, int $ownerUserId): bool
    {
        return $user->isInternalLike();
    }

    public function assertCanAccessOwnership(User $user, int $createdByUserId, int $ownerUserId): void
    {
        abort_unless(
            $this->canAccessOwnership($user, $createdByUserId, $ownerUserId),
            403,
            __('api.exceptions.forbidden')
        );
    }

    public function assertCanAccessRfq(User $user, object $request): void
    {
        $this->assertCanAccessOwnership(
            $user,
            (int) ($request->created_by_user_id ?? 0),
            (int) ($request->person_in_charge_user_id ?? 0),
        );
    }

    public function assertCanAccessRfqId(User $user, int $requestId): void
    {
        $exists = DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->exists();
        abort_if(! $exists, 404, __('api.quotation_request.not_found'));
        $this->assertCanAccessOwnership($user, 0, 0);
    }

    public function assertCanAccessQuotationId(User $user, int $quotationId): void
    {
        $requestId = (int) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('quotation_request_id') ?? 0);
        abort_if($requestId < 1, 404, __('api.exceptions.model_not_found'));

        $this->assertCanAccessRfqId($user, $requestId);
    }

    public function assertCanAccessRequestItemId(User $user, int $itemId): void
    {
        $requestId = (int) (DB::connection('procurement')->table('quotation_request_items')
            ->where('id', $itemId)
            ->value('quotation_request_id') ?? 0);
        abort_if($requestId < 1, 404, __('api.exceptions.model_not_found'));

        $this->assertCanAccessRfqId($user, $requestId);
    }

    public function assertCanAccessReview(User $user, object $review): void
    {
        $this->assertCanAccessOwnership(
            $user,
            (int) ($review->created_by_user_id ?? 0),
            (int) ($review->person_in_charge_user_id ?? 0),
        );
    }

    public function canApproveReview(User $user, object $review): bool
    {
        if (! $user->isInternalLike()) {
            return false;
        }

        return $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_APPROVE'));
    }

    public function assertCanApproveReview(User $user): void
    {
        $this->authorization->authorize($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_APPROVE'));
    }

    public function canEditReview(User $user, object $review): bool
    {
        return $this->canAccessOwnership(
            $user,
            (int) ($review->created_by_user_id ?? 0),
            (int) ($review->person_in_charge_user_id ?? 0),
        );
    }

    public function canActAsBuyer(User $user, object $review): bool
    {
        if (! $user->isInternalLike()) {
            return false;
        }

        $actorId = (int) $user->id;

        return $actorId === (int) ($review->created_by_user_id ?? 0)
            || $actorId === (int) ($review->person_in_charge_user_id ?? 0);
    }

    /**
     * @return array<string, bool|string|null>
     */
    public function buildReviewPermissions(User $user, object $header): array
    {
        $status = (string) ($header->status ?? '');
        $bravoUnavailable = (bool) ($header->qc_bravo_unavailable ?? false);
        $qcDocStatus = array_key_exists('qc_doc_status', (array) $header) && $header->qc_doc_status !== null
            ? (int) $header->qc_doc_status
            : -1;

        $canAccess = $this->canEditReview($user, $header);
        $canBuyer = $this->canActAsBuyer($user, $header);
        $canUpdate = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_UPDATE'));
        $canSubmit = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_SUBMIT'));
        $canEvaluate = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_RUN_EVALUATION'));
        $canApproveFn = $this->canApproveReview($user, $header);
        $canRejectFn = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_REJECT'));
        $canCancelFn = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_CANCEL'));
        $buyerEditable = in_array($status, [
            QuotationStatus::SLUG_PENDING_EVALUATION,
            QuotationStatus::SLUG_REJECTED,
        ], true) && $canBuyer;

        $pendingApproval = $status === QuotationStatus::SLUG_PENDING_APPROVAL;
        $canDecide = $pendingApproval && ! $bravoUnavailable;

        $opFlags = app(QuotationReviewService::class)->flagsForReview($header);
        $submitInProgress = (bool) ($opFlags['submit_in_progress'] ?? false);
        $approvalInProgress = (bool) ($opFlags['approval_in_progress'] ?? false);

        $canApproveL1 = $canDecide && ! $approvalInProgress && $qcDocStatus === 1 && $canApproveFn;
        $canApproveL2 = $canDecide && ! $approvalInProgress && $qcDocStatus === 2 && $this->canFinalApproveQc($user, $header);
        $canRejectL1 = $canDecide && ! $approvalInProgress && $qcDocStatus === 1 && ($canRejectFn || $canApproveFn);
        $canRejectL2 = $canDecide && ! $approvalInProgress && $qcDocStatus === 2 && $this->canFinalApproveQc($user, $header);
        $canCancelPending = $canDecide && ! $approvalInProgress && $canCancelFn && (
            ($qcDocStatus === 1 && $canApproveFn)
            || ($qcDocStatus === 2 && $this->canFinalApproveQc($user, $header))
        );

        return [
            'can_view' => $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REVIEW'), config('auth.authz.FN_VIEW')),
            'can_edit' => $buyerEditable && $canUpdate && ! $submitInProgress,
            'can_update_selection' => $buyerEditable && $canUpdate && ! $submitInProgress,
            'can_submit' => $buyerEditable && $canSubmit && ! $submitInProgress,
            'can_run_evaluation' => $status === QuotationStatus::SLUG_DRAFT && $canBuyer && $canEvaluate,
            'can_approve' => $canApproveL1 || $canApproveL2,
            'can_approve_level1' => $canApproveL1,
            'can_approve_level2' => $canApproveL2,
            'can_reject' => $canRejectL1 || $canRejectL2,
            'can_cancel' => (($status === QuotationStatus::SLUG_DRAFT && $canAccess && $canCancelFn)
                || $canCancelPending) && ! $submitInProgress,
            'qc_bravo_unavailable' => $bravoUnavailable,
            'submit_in_progress' => $submitInProgress,
            'approval_in_progress' => $approvalInProgress,
            'approval_stage' => $pendingApproval
                ? ($qcDocStatus === 2 ? 'level2' : ($qcDocStatus === 1 ? 'level1' : null))
                : null,
        ];
    }

    /**
     * Duyệt cấp 2:
     * - EmployeeId2 != null → actor Bravo EmployeeId phải khớp (không fallback APPROVE).
     * - EmployeeId2 null (multi-PR) → cần FN_APPROVE + SoD enforced at approveLevelTwo.
     */
    public function canFinalApproveQc(User $user, object $header): bool
    {
        if (! $user->isInternalLike()) {
            return false;
        }

        if ((bool) ($header->qc_bravo_unavailable ?? false)) {
            return false;
        }

        if (array_key_exists('qc_employee_id2', (array) $header) === false && ! property_exists($header, 'qc_employee_id2')) {
            return false;
        }

        $employeeId2Raw = $header->qc_employee_id2;
        if ($employeeId2Raw === null) {
            // Genuine NULL on Bravo (multi-PR) — same APPROVE permission as L1.
            return $this->canApproveReview($user, $header);
        }

        $employeeId2 = (int) $employeeId2Raw;
        if ($employeeId2 < 1) {
            return $this->canApproveReview($user, $header);
        }

        $actorEmployeeId = (int) ($this->userRepository->bravoResolveEmployeeId((string) $user->username) ?? 0);

        return $actorEmployeeId > 0 && $actorEmployeeId === $employeeId2;
    }

    public function canRejectPendingReview(User $user, object $header): bool
    {
        if (! $user->isInternalLike() || (bool) ($header->qc_bravo_unavailable ?? false)) {
            return false;
        }

        if ((string) ($header->status ?? '') !== QuotationStatus::SLUG_PENDING_APPROVAL) {
            return false;
        }

        $qcDocStatus = array_key_exists('qc_doc_status', (array) $header) && $header->qc_doc_status !== null
            ? (int) $header->qc_doc_status
            : -1;

        if ($qcDocStatus === 1) {
            return $this->canApproveReview($user, $header)
                || $this->authorization->can(
                    $user,
                    config('auth.authz.MODULE_QUOTATION_REVIEW'),
                    config('auth.authz.FN_REJECT'),
                );
        }

        if ($qcDocStatus === 2) {
            return $this->canFinalApproveQc($user, $header);
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, bool>
     */
    public function buildRfqListPermissions(User $user, array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $canView = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REQUEST'), config('auth.authz.FN_VIEW'));
        $canUpdate = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REQUEST'), config('auth.authz.FN_UPDATE'));
        $canSend = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REQUEST'), config('auth.authz.FN_SEND'));
        $canCancel = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REQUEST'), config('auth.authz.FN_CANCEL'));
        $canComplete = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION_REQUEST'), config('auth.authz.FN_COMPLETE'));

        return [
            'can_view' => $canView,
            'can_edit' => $canUpdate,
            'can_send' => $canSend && ($row['can_send'] ?? false) === true,
            'can_cancel' => $canCancel && $status === QuotationStatus::SLUG_DRAFT,
            'can_complete' => $canComplete
                && $status === QuotationStatus::SLUG_PENDING_EVALUATION
                && ($row['can_complete'] ?? false) === true,
        ];
    }

    public function canForceCompleteRfq(User $user): bool
    {
        return $this->authorization->can(
            $user,
            config('auth.authz.MODULE_QUOTATION_REQUEST'),
            config('auth.authz.FN_FORCE_COMPLETE'),
        );
    }

    public function assertCanForceCompleteRfq(User $user): void
    {
        abort_unless(
            $this->canForceCompleteRfq($user),
            403,
            __('api.quotation_request.val_force_complete_forbidden')
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, bool>
     */
    public function buildQuotationListPermissions(User $user, array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $rfqStatus = (string) ($row['quotation_request_status'] ?? $row['rfq_status'] ?? '');
        $canView = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION'), config('auth.authz.FN_VIEW'));
        $canCancel = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION'), config('auth.authz.FN_CANCEL'));
        $canExtend = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION'), config('auth.authz.FN_EXTEND'));
        $canReturn = $this->authorization->can($user, config('auth.authz.MODULE_QUOTATION'), config('auth.authz.FN_RETURN'));

        return [
            'can_view' => $canView,
            'can_cancel' => $canCancel,
            'can_extend' => $canExtend,
            'can_return' => $canReturn,
            'can_edit' => $canView && ! in_array($status, [
                QuotationStatus::SLUG_COMPLETED,
                QuotationStatus::SLUG_CANCELLED,
            ], true),
            'can_cancel_action' => $canCancel
                && ! in_array($rfqStatus, [
                    QuotationStatus::SLUG_COMPLETED,
                    QuotationStatus::SLUG_CANCELLED,
                ], true),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, bool|string|null>
     */
    public function buildReviewListPermissions(User $user, array $row): array
    {
        $header = (object) [
            'status' => (string) ($row['status'] ?? ''),
            'created_by_user_id' => (int) ($row['created_by_user_id'] ?? 0),
            'person_in_charge_user_id' => (int) ($row['person_in_charge_user_id'] ?? 0),
            'biz_doc_id_qc' => $row['biz_doc_id_qc'] ?? null,
            'qc_doc_status' => $row['qc_doc_status'] ?? null,
            'qc_employee_id2' => array_key_exists('qc_employee_id2', $row) ? $row['qc_employee_id2'] : null,
            'qc_bravo_unavailable' => $row['qc_bravo_unavailable'] ?? false,
        ];

        return $this->buildReviewPermissions($user, $header);
    }
}
