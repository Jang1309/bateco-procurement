<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Notifications\QuoteManagement\QuotationRespondedInternalNotification;
use App\Notifications\QuoteManagement\QuotationSupplierMilestoneNotification;
use App\Repositories\CurrencyRepository;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Repositories\UserRepository;
use App\Rules\QuoteManagementRule;
use App\Services\CurrencyService;
use App\Services\MailService;
use App\Services\SupplierAccessService;
use Illuminate\Database\Query\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuotationService
{
    private const BRAVO_CONNECTION = 'bravo';

    private const QUOTATION_CANCELLABLE_STATUSES = [
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_RETURNED,
        QuotationStatus::SLUG_RESPONDED,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    private const QUOTATION_EXTENDABLE_STATUSES = [
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_RETURNED,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    /** Draft: mã hàng + ngày. Sau gửi: chỉ ngày (cùng nhóm status gia hạn). */
    private const QUOTATION_ITEM_DATE_EDITABLE_STATUSES = [
        QuotationStatus::SLUG_DRAFT,
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_RETURNED,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    public function __construct(
        private readonly QuotationRepository $quotationRepository,
        private readonly QuotationRequestService $requestService,
        private readonly CurrencyService $currencyService,
        private readonly MailService $mailService,
        private readonly UserRepository $userRepository,
        private readonly InternalQuoteAccessService $accessService,
        private readonly SupplierAccessService $supplierAccess,
    ) {}

    public function listForSupplier(
        int $customerId,
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'desc',
        ?string $status = null,
        ?int $responderUserId = null,
        bool $includeAssignmentMeta = false,
    ): array {
        $result = $this->quotationRepository->listForSupplier(
            customerId: $customerId,
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            search: $search,
            filters: $filters,
            status: $status,
            responderUserId: $responderUserId,
        );

        if ($includeAssignmentMeta && $responderUserId !== null && $responderUserId > 0) {
            $result['meta'] = [
                'has_assigned_quotations' => $this->quotationRepository->supplierEmployeeHasAssignedQuotations(
                    $customerId,
                    $responderUserId
                ),
            ];
        }

        $result['items'] = $this->enrichSupplierQuotationListItems($result['items']);

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForSupplier(int $quotationId, int $customerId, ?int $responderUserId = null): ?array
    {
        $row = $this->quotationRepository->findForSupplier($quotationId, $customerId, $responderUserId);
        if ($row === null) {
            return null;
        }

        $enriched = $this->enrichSupplierQuotationListItems([$row]);

        return $enriched[0] ?? null;
    }

    /**
     * Supplier portal list: grid dùng tên hiển thị; modal phản hồi dùng person_in_charge_lookup_label.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichSupplierQuotationListItems(array $items): array
    {
        $items = $this->appendResponseLockedMeta($items);
        $items = $this->currencyService->enrichQuotationItems($items);

        $items = $this->userRepository->hydrateRowsWithUserDisplayNames($items, [
            'person_in_charge_username' => 'person_in_charge_user_id',
            'responder_username' => 'responder',
        ]);

        return $this->userRepository->hydrateRowsWithUserLookupLabels($items, [
            'person_in_charge_lookup_label' => 'person_in_charge_user_id',
            'responder_lookup_label' => 'responder',
        ]);
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listAllQuotations(
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'desc',
        ?string $status = null,
        ?int $quotationRequestId = null,
    ): array {
        $actor = $this->authUser();
        $applyScope = fn (Builder $q) => $this->requestService->applyRequestScope($q, $actor);

        $result = $this->quotationRepository->listAll(
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            search: $search,
            filters: $filters,
            status: $status,
            quotationRequestId: $quotationRequestId,
            applyRequestScope: $applyScope,
        );

        $companyCodes = [];
        foreach (($result['items'] ?? []) as $row) {
            $code = trim((string) ($row['company_code'] ?? ''));
            if ($code !== '') {
                $companyCodes[] = $code;
            }
        }
        $companyCodes = array_values(array_unique($companyCodes));

        if ($companyCodes !== []) {
            $lookup = DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B20Customer WITH (NOLOCK)'))
                ->where('B20Customer.IsGroup', 0)
                ->where('B20Customer.IsActive', 1)
                ->whereIn('B20Customer.Code', array_map('strval', $companyCodes))
                ->pluck('B20Customer.Name', 'B20Customer.Code')
                ->map(static fn ($v) => is_string($v) ? trim($v) : '')
                ->all();

            foreach ($result['items'] as &$row) {
                $code = trim((string) ($row['company_code'] ?? ''));
                $name = $code !== '' ? ($lookup[$code] ?? '') : '';
                $row['supplier_name'] = $name !== '' ? $name : ($code !== '' ? $code : null);
            }
            unset($row);
        } else {
            foreach ($result['items'] as &$row) {
                $code = trim((string) ($row['company_code'] ?? ''));
                $row['supplier_name'] = $code !== '' ? $code : null;
            }
            unset($row);
        }

        $result['items'] = $this->enrichQuotationListItems($result['items']);

        $actor = $this->authUser();
        foreach ($result['items'] as &$row) {
            $row['permissions'] = $this->accessService->buildQuotationListPermissions($actor, $row);
        }
        unset($row);

        return $result;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listQuotationItems(int $quotationId, array $params = []): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        abort_unless(
            DB::connection('procurement')->table('quotations')->where('id', $quotationId)->exists(),
            404,
            __('api.exceptions.model_not_found')
        );

        $this->requestService->assertCanAccessQuotationId($this->authUser(), $quotationId);

        return $this->quotationRepository->listItemsByQuotationId(
            quotationId: $quotationId,
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            filters: $filters,
        );
    }

    /**
     * Danh sách sản phẩm cần báo giá (hỗ trợ pagination / sort / filter cho AG Grid).
     *
     * @return array{items: list<array<string, mixed>>, total: int, currency: array{code: string, exchange_rate: ?float}}
     */
    public function listQuotationItemsForReply(int $quotationId, int $customerId, array $params = []): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        $result = $this->quotationRepository->listItemsForReply(
            quotationId: $quotationId,
            customerId: $customerId,
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            filters: $filters,
        );

        abort_if($result === null, 403, __('api.supplier_portal.no_customer_id'));

        return $result;
    }

    /**
     * @param  list<array{
     *   id: int,
     *   response_type: string,
     *   moq: ?float,
     *   no_quote_reason: ?string
     * }>  $items
     */
    public function respondToQuotation(
        int $quotationId,
        int $customerId,
        array $items,
        int $actorUserId,
        string $currencyCode,
        ?float $currencyRate = null,
        array $header = [],
    ): void {
        $bizDocIds = $this->quotationRepository->bizDocIdsForCustomerId($customerId);
        abort_if($bizDocIds === [], 403, __('api.supplier_portal.no_customer_id'));

        $becameResponded = false;

        DB::connection('procurement')->transaction(function () use (
            $quotationId,
            $bizDocIds,
            $items,
            $actorUserId,
            $currencyCode,
            $currencyRate,
            $header,
            &$becameResponded,
        ): void {
            // Lock order chuẩn: RFQ → quotation (tránh deadlock với process-expired / extend).
            $requestIdForLock = (int) (DB::connection('procurement')->table('quotations')
                ->where('id', $quotationId)
                ->whereIn('biz_doc_id_qr', $bizDocIds)
                ->value('quotation_request_id') ?? 0);
            abort_if($requestIdForLock < 1, 403, __('api.supplier_portal.no_customer_id'));

            DB::connection('procurement')->table('quotation_requests')
                ->where('id', $requestIdForLock)
                ->lockForUpdate()
                ->first();

            $quotation = DB::connection('procurement')->table('quotations')
                ->join('quotation_requests', 'quotation_requests.id', '=', 'quotations.quotation_request_id')
                ->where('quotations.id', $quotationId)
                ->whereIn('quotations.biz_doc_id_qr', $bizDocIds)
                ->select([
                    'quotations.id',
                    'quotations.responder',
                    'quotations.status_id',
                    'quotations.expired_date',
                    'quotations.quotation_request_id',
                    'quotation_requests.expired_date AS rfq_expired_date',
                ])
                ->lockForUpdate()
                ->first();
            abort_if($quotation === null, 403, __('api.supplier_portal.no_customer_id'));

            $quotation->status = QuotationStatus::slugOf((int) $quotation->status_id);

            if ((string) $quotation->status === QuotationStatus::SLUG_DRAFT) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_quotation_not_editable')],
                ]);
            }

            if ((string) $quotation->status === QuotationStatus::SLUG_CANCELLED) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_quotation_cancelled')],
                ]);
            }

            if ((string) $quotation->status === QuotationStatus::SLUG_PENDING_EVALUATION) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_quotation_not_editable')],
                ]);
            }

            // Apply expiry transitions before accept/reject so stale pending rows are cancelled first.
            $this->requestService->applyRfqExpiryIfDuePublic((int) $quotation->quotation_request_id);

            $quotation = DB::connection('procurement')->table('quotations')
                ->join('quotation_requests', 'quotation_requests.id', '=', 'quotations.quotation_request_id')
                ->where('quotations.id', $quotationId)
                ->select([
                    'quotations.id',
                    'quotations.responder',
                    'quotations.status_id',
                    'quotations.expired_date',
                    'quotations.quotation_request_id',
                    'quotation_requests.expired_date AS rfq_expired_date',
                ])
                ->first();
            $statusBefore = $quotation === null ? null : QuotationStatus::slugOf((int) $quotation->status_id);
            abort_if($quotation === null, 403, __('api.supplier_portal.no_customer_id'));
            $quotation->status = QuotationStatus::slugOf((int) $quotation->status_id);

            $this->assertSupplierCanRespond($quotation);

            $submittedIds = array_values(array_unique(array_map(
                static fn (array $row) => (int) ($row['id'] ?? 0),
                $items
            )));
            $submittedIds = array_values(array_filter($submittedIds, static fn ($id) => $id > 0));
            if ($submittedIds === []) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_no_items_to_respond')],
                ]);
            }

            // Ownership: every submitted id must belong to this quotation.
            $ownedIds = DB::connection('procurement')->table('quotation_items')
                ->where('quotation_id', $quotationId)
                ->whereIn('id', $submittedIds)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();
            sort($ownedIds);
            $sortedSubmit = $submittedIds;
            sort($sortedSubmit);
            if ($ownedIds !== $sortedSubmit) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_item_not_owned')],
                ]);
            }

            $awaitingIds = $this->quotationRepository->findRespondableItemIds($quotationId);
            $unlockedIds = $this->filterRespondableUnlockedItemIds(
                $quotationId,
                $awaitingIds,
                isset($quotation->rfq_expired_date) ? (string) $quotation->rfq_expired_date : null,
                isset($quotation->expired_date) ? (string) $quotation->expired_date : null,
                (string) $quotation->status,
            );
            $unlockedSet = array_fill_keys($unlockedIds, true);

            foreach ($submittedIds as $itemId) {
                if (! isset($unlockedSet[$itemId])) {
                    throw ValidationException::withMessages([
                        'items' => [__('api.supplier_portal.val_line_response_locked')],
                    ]);
                }
            }

            if ($unlockedIds === []) {
                throw ValidationException::withMessages([
                    'items' => [__('api.supplier_portal.val_quotation_locked')],
                ]);
            }

            foreach ($items as $idx => $item) {
                if (($item['response_type'] ?? '') === 'no_quote' && trim((string) ($item['no_quote_reason'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'items' => [__('validation.fields.supplier_portal.no_quote_reason_required')],
                    ]);
                }
                if (($item['response_type'] ?? '') === 'quote') {
                    $rawMoq = $item['moq'] ?? null;
                    $qty = ($rawMoq === null || $rawMoq === '') ? null : (float) $rawMoq;
                    $before = max(0.0, (float) ($item['unit_price_before_tax'] ?? 0));
                    $items[$idx]['vat_rate'] = isset($item['vat_rate']) && $item['vat_rate'] !== null && $item['vat_rate'] !== ''
                        ? QuoteManagementRule::clampVatRate($item['vat_rate'])
                        : null;
                    if ($qty === null || $qty <= 0 || $before <= 0) {
                        throw ValidationException::withMessages([
                            'items' => [__('validation.fields.supplier_portal.quote_line_required')],
                        ]);
                    }
                }
            }

            $responderId = $actorUserId;
            $code = strtoupper(trim($currencyCode));
            $rate = $currencyRate ?? app(CurrencyRepository::class)->buyingRateForCode($code);
            $this->quotationRepository->assignResponder($quotationId, $actorUserId, $currencyCode, $rate);

            $this->quotationRepository->applySupplierResponses(
                $quotationId,
                $items,
                $responderId,
                $currencyCode,
                $currencyRate,
                $header,
            );

            $requestId = (int) $quotation->quotation_request_id;
            $this->requestService->recalculateQuotationStatus($quotationId);

            $requestItemIds = DB::connection('procurement')->table('quotation_items')
                ->where('quotation_id', $quotationId)
                ->pluck('quotation_request_item_id')
                ->map(static fn ($id) => (int) $id)
                ->unique()
                ->all();

            foreach ($requestItemIds as $requestItemId) {
                $this->requestService->recalculateRfqItemStatus($requestItemId);
            }

            $this->requestService->recalculateRfqStatus($requestId);

            $statusId = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('status_id');
            // recalcQuotation() ends a fully answered quotation at "responded"; mail only on that transition.
            $becameResponded = $statusId !== null
                && $statusBefore !== QuotationStatus::SLUG_RESPONDED
                && QuotationStatus::slugOf((int) $statusId) === QuotationStatus::SLUG_RESPONDED;
        });

        if ($becameResponded) {
            $this->notifyInternalPersonInChargeOnRespond($quotationId, $actorUserId);
        }
    }

    /**
     * @param  array<int, array{id: int|string, return_reason: string}>  $items
     */
    public function returnQuotationToSupplier(int $quotationId, array $items): void
    {
        $quotation = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first(['id', 'quotation_request_id', 'status_id']);
        if ($quotation === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $this->assertBuyerQuotationRfqNotExpired($quotationId);
        $this->assertBuyerCanReturnQuotationToSupplier($quotation);
        // Fast-fail before building payload; TX re-checks under RFQ lock below.
        $this->requestService->assertNoActiveReviewBlockingBuyerMutation((int) $quotation->quotation_request_id);

        $itemReasonById = [];
        foreach ($items as $i) {
            if (! is_array($i)) {
                continue;
            }
            $id = (int) ($i['id'] ?? 0);
            $reason = trim((string) ($i['return_reason'] ?? ''));
            if ($id < 1 || $reason === '') {
                continue;
            }
            $itemReasonById[$id] = $reason;
        }

        if ($itemReasonById === []) {
            throw ValidationException::withMessages([
                'items' => [__('api.quotation_request.val_return_items')],
            ]);
        }

        $ids = array_keys($itemReasonById);

        $validIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('id', $ids)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_RESPONDED,
                QuotationStatus::SLUG_NO_QUOTE,
            ]))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if (count($validIds) !== count($ids)) {
            throw ValidationException::withMessages([
                'items' => [__('api.quotation_request.val_return_items')],
            ]);
        }

        $requestId = (int) $quotation->quotation_request_id;

        DB::connection('procurement')->transaction(function () use ($quotationId, $itemReasonById, $requestId): void {
            // Lock order: RFQ → quotation; re-assert active Review under lock (anti-TOCTOU).
            $this->requestService->lockRfqAndAssertNoActiveReview($requestId);
            DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first();
            $this->quotationRepository->markItemsReturned($quotationId, $itemReasonById);
            $this->quotationRepository->unlockQuotationsByRequestIds([$requestId]);
            $this->requestService->recalcRequestTree($requestId);
        });

        $this->notifyOnQuotationReturned($quotationId, (int) $this->authUser()->id);
    }

    /**
     * @param  list<int>  $itemIds  quotation_items.id
     */
    public function cancelQuotationItemsByIds(int $quotationId, array $itemIds, string $cancelReason): int
    {
        $cancelReason = trim($cancelReason);
        if ($cancelReason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => [__('validation.fields.quotation_request.cancel_reason_required')],
            ]);
        }

        $itemIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int) $id, $itemIds), static fn ($id) => $id > 0)));
        if ($itemIds === []) {
            throw ValidationException::withMessages([
                'item_ids' => [__('api.quotation_request.val_cancel_quotation_items')],
            ]);
        }

        $quotation = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first();
        if ($quotation === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $this->assertBuyerQuotationRfqNotExpired($quotationId);

        $requestId = (int) ($quotation->quotation_request_id ?? 0);
        $request = $this->requestService->findRequestById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->requestService->assertCanAccessRequest($this->authUser(), $request);

        $rfqStatus = (string) ($request->status ?? '');
        if (in_array($rfqStatus, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_cancel_quotation_rfq_status')],
            ]);
        }

        $quotationStatus = QuotationStatus::slugOf((int) $quotation->status_id);
        if (! in_array($quotationStatus, self::QUOTATION_CANCELLABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_cancel_quotation_status')],
            ]);
        }

        $this->requestService->assertNoActiveReviewBlockingBuyerMutation($requestId);

        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $completedId = QuotationStatus::idOf(QuotationStatus::SLUG_COMPLETED);

        $validIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('id', $itemIds)
            ->whereNotIn('status_id', [$cancelledId, $completedId])
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if (count($validIds) !== count($itemIds)) {
            throw ValidationException::withMessages([
                'item_ids' => [__('api.quotation_request.val_cancel_quotation_items')],
            ]);
        }

        DB::connection('procurement')->transaction(function () use ($quotationId, $validIds, $cancelReason, $requestId): void {
            $this->requestService->lockRfqAndAssertNoActiveReview($requestId);
            DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first();
            $this->quotationRepository->cancelQuotationItemsByIds($quotationId, $validIds, $cancelReason);
            $this->quotationRepository->cancelQuotationIfNoActiveItems($quotationId);
            $this->requestService->recalculateQuotationStatus($quotationId);
        });

        return count($validIds);
    }

    /**
     * Đổi sản phẩm gắn với 1 dòng báo giá — chỉ khi báo giá đang ở trạng thái nháp (draft). Ghi đè
     * thẳng ItemId lên CẢ dòng PR gốc (B30BizDocDetail, để các báo giá khác cùng tham chiếu dòng PR
     * này cũng nhận đúng sản phẩm) lẫn dòng QR của chính báo giá này (để hiển thị đúng ngay lập tức).
     *
     * @return array{item_code: string, item_name: string, item_group_code: string, item_group_name: string, unit: string}
     */
    /**
     * Cập nhật mã hàng và/hoặc ngày cần báo giá cho 1 dòng sản phẩm báo giá (DocCode = QR).
     * Chỉ cập nhật B30BizDocDetail phía QR (row_id_qr) — không đụng tới dòng PR gốc (yêu cầu hỏi hàng).
     *
     * @return array{item_code?: string, item_name?: string, item_group_code?: string, item_group_name?: string, unit?: string, estimated_quotation_date?: string}
     */
    public function updateQuotationItem(int $quotationId, int $itemId, ?string $itemCode, ?string $estimatedQuotationDate): array
    {
        return DB::connection('procurement')->transaction(function () use ($quotationId, $itemId, $itemCode, $estimatedQuotationDate): array {
            return $this->updateQuotationItemInsideTransaction($quotationId, $itemId, $itemCode, $estimatedQuotationDate);
        });
    }

    /**
     * @return array{item_code?: string, item_name?: string, item_group_code?: string, item_group_name?: string, unit?: string, estimated_quotation_date?: string|null}
     */
    private function updateQuotationItemInsideTransaction(int $quotationId, int $itemId, ?string $itemCode, ?string $estimatedQuotationDate): array
    {
        $itemCode = $itemCode !== null ? trim($itemCode) : null;
        $estimatedProvided = $estimatedQuotationDate !== null;
        $estimatedQuotationDate = $estimatedProvided ? trim($estimatedQuotationDate) : null;

        if ($itemCode === null && ! $estimatedProvided) {
            throw ValidationException::withMessages([
                'item_code' => [__('validation.fields.quotation_request.quotation_item_update_fields_required')],
            ]);
        }
        if ($itemCode === '') {
            throw ValidationException::withMessages([
                'item_code' => [__('validation.fields.quotation_request.item_code_required')],
            ]);
        }

        $requestIdForLock = (int) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('quotation_request_id') ?? 0);
        if ($requestIdForLock > 0) {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestIdForLock)->lockForUpdate()->first();
        }

        $quotation = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first();
        if ($quotation === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $this->requestService->assertCanAccessQuotationId($this->authUser(), $quotationId);

        $quotationStatus = QuotationStatus::slugOf((int) $quotation->status_id);
        if (! in_array($quotationStatus, self::QUOTATION_ITEM_DATE_EDITABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_quotation_item_date_editable_status')],
            ]);
        }

        $clearEstimatedDate = false;
        if ($estimatedProvided && $estimatedQuotationDate === '') {
            if ($quotationStatus !== QuotationStatus::SLUG_DRAFT) {
                throw ValidationException::withMessages([
                    'estimated_quotation_date' => [__('api.quotation_request.val_estimated_date_clear_forbidden')],
                ]);
            }
            $clearEstimatedDate = true;
            $estimatedQuotationDate = null;
        }

        if ($quotationStatus !== QuotationStatus::SLUG_DRAFT) {
            $this->assertBuyerQuotationRfqNotExpired($quotationId);
            QuoteManagementRule::assertQuotationNotExpiredForBuyerAction(
                isset($quotation->expired_date) ? (string) $quotation->expired_date : null,
                'estimated_quotation_date',
            );
            if ($itemCode !== null) {
                throw ValidationException::withMessages([
                    'item_code' => [__('api.quotation_request.val_quotation_product_editable_draft_only')],
                ]);
            }
        }

        if ($estimatedQuotationDate !== null) {
            $estimatedQuotationDate = QuoteManagementRule::normalizeDateString($estimatedQuotationDate);
            $request = DB::connection('procurement')->table('quotation_requests')
                ->where('id', (int) ($quotation->quotation_request_id ?? 0))
                ->first(['request_date', 'expired_date']);
            $requestDate = trim((string) ($request->request_date ?? ''));
            $maxDate = trim((string) ($quotation->expired_date ?? ''));

            if ($requestDate !== '') {
                $requestDate = QuoteManagementRule::normalizeDateString($requestDate);
            }
            if ($maxDate !== '') {
                $maxDate = QuoteManagementRule::normalizeDateString($maxDate);
            }

            $minDate = $requestDate;
            if ($quotationStatus !== QuotationStatus::SLUG_DRAFT) {
                $today = \Carbon\Carbon::today()->toDateString();
                if ($minDate === '' || $minDate < $today) {
                    $minDate = $today;
                }
                QuoteManagementRule::assertExpiredNotBeforeToday($estimatedQuotationDate, 'estimated_quotation_date');
            }

            QuoteManagementRule::assertDateWithinInclusiveRange(
                $estimatedQuotationDate,
                $minDate !== '' ? $minDate : null,
                $maxDate !== '' ? $maxDate : null,
                'estimated_quotation_date',
            );
        }

        $quotationItem = DB::connection('procurement')->table('quotation_items')
            ->where('id', $itemId)
            ->where('quotation_id', $quotationId)
            ->first(['id', 'row_id_qr']);
        if ($quotationItem === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $rowIdQr = trim((string) ($quotationItem->row_id_qr ?? ''));
        $result = [];

        if ($itemCode !== null) {
            $newItem = DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B20Item WITH (NOLOCK)'))
                ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
                ->where('B20Item.code', $itemCode)
                ->where('B20Item.IsGroup', 0)
                ->where('B20Item.IsActive', 1)
                ->selectRaw('
                    B20Item.Id               AS id,
                    B20Item.code             AS code,
                    B20Item.Name             AS name,
                    B20Item.Unit             AS unit,
                    B20ItemGroup.code        AS item_group_code,
                    B20ItemGroup.Name        AS item_group_name
                ')
                ->first();
            if ($newItem === null) {
                throw ValidationException::withMessages([
                    'item_code' => [__('api.quotation_request.val_item_not_found')],
                ]);
            }

            $newItemId = (int) $newItem->id;
            $newUnit = trim((string) ($newItem->unit ?? ''));

            if ($rowIdQr !== '') {
                DB::connection(self::BRAVO_CONNECTION)
                    ->table('B30BizDocDetail')
                    ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
                    ->update(['ItemId' => $newItemId, 'Unit' => $newUnit]);
            }

            $result['item_code'] = trim((string) $newItem->code);
            $result['item_name'] = trim((string) $newItem->name);
            $result['item_group_code'] = trim((string) ($newItem->item_group_code ?? ''));
            $result['item_group_name'] = trim((string) ($newItem->item_group_name ?? ''));
            $result['unit'] = $newUnit;
        }

        if ($estimatedQuotationDate !== null || $clearEstimatedDate) {
            $oldEstimated = null;
            if ($rowIdQr === '') {
                throw ValidationException::withMessages([
                    'estimated_quotation_date' => [__('api.quotation_request.val_bravo_row_missing')],
                ]);
            }

            $targetEstimated = $clearEstimatedDate ? null : $estimatedQuotationDate;
            $audit = app(QuoteDeadlineMailService::class);
            $actorUserId = (int) ($this->authUser()->id ?? 0);
            $outboxId = 0;

            try {
                $oldRaw = DB::connection(self::BRAVO_CONNECTION)
                    ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                    ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
                    ->value('EstimatedQuotationDate');
                if ($oldRaw instanceof \DateTimeInterface) {
                    $oldEstimated = $oldRaw->format('Y-m-d');
                } elseif ($oldRaw !== null && $oldRaw !== '') {
                    $oldEstimated = QuoteManagementRule::normalizeDateString((string) $oldRaw);
                }

                // Same-value: SQL Server may return 0 affected rows — treat as success.
                if ($oldEstimated === $targetEstimated) {
                    $result['estimated_quotation_date'] = $targetEstimated;

                    return $result;
                }

                $outboxId = $audit->createEstimatedDateSyncOutbox(
                    $itemId,
                    $rowIdQr,
                    $oldEstimated,
                    $targetEstimated,
                    $actorUserId,
                );

                $affected = DB::connection(self::BRAVO_CONNECTION)
                    ->table('B30BizDocDetail')
                    ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
                    ->update(['EstimatedQuotationDate' => $targetEstimated]);

                if ($affected < 1) {
                    $verifyRaw = DB::connection(self::BRAVO_CONNECTION)
                        ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                        ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
                        ->value('EstimatedQuotationDate');
                    $verified = null;
                    if ($verifyRaw instanceof \DateTimeInterface) {
                        $verified = $verifyRaw->format('Y-m-d');
                    } elseif ($verifyRaw !== null && $verifyRaw !== '') {
                        $verified = QuoteManagementRule::normalizeDateString((string) $verifyRaw);
                    }

                    if ($verified !== $targetEstimated) {
                        $audit->markEstimatedDateSyncFailed($outboxId, 'bravo_update_affected_0_mismatch');
                        throw ValidationException::withMessages([
                            'estimated_quotation_date' => [__('api.quotation_request.val_bravo_update_failed')],
                        ]);
                    }
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                if ($outboxId > 0) {
                    $audit->markEstimatedDateSyncFailed($outboxId, $e->getMessage());
                }
                throw ValidationException::withMessages([
                    'estimated_quotation_date' => [__('api.quotation_request.val_bravo_update_failed')],
                ]);
            }

            try {
                $audit->logChange(
                    'quotation_item',
                    $itemId,
                    $oldEstimated,
                    $targetEstimated,
                    $actorUserId,
                    'estimated_quotation_date',
                    $clearEstimatedDate ? 'clear' : 'extend_or_set',
                );
                $audit->markEstimatedDateSyncSynced($outboxId);
            } catch (Throwable $e) {
                // Bravo already updated — leave outbox pending_audit for reconcile.
                report($e);
            }

            $result['estimated_quotation_date'] = $targetEstimated;
        }

        return $result;
    }

    public function extendQuotationDeadline(int $quotationId, string $expiredDate): void
    {
        $expiredDate = trim($expiredDate);
        if ($expiredDate === '') {
            throw ValidationException::withMessages([
                'expired_date' => [__('validation.fields.quotation_request.expired_required')],
            ]);
        }

        $expiredDate = QuoteManagementRule::normalizeDateString($expiredDate);

        $quotation = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first();
        if ($quotation === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $this->assertBuyerQuotationRfqNotExpired($quotationId);

        $requestId = (int) ($quotation->quotation_request_id ?? 0);
        $request = $this->requestService->findRequestById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->requestService->assertCanAccessRequest($this->authUser(), $request);

        $rfqStatus = (string) ($request->status ?? '');
        if (in_array($rfqStatus, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_extend_quotation_rfq_status')],
            ]);
        }

        $quotationStatus = QuotationStatus::slugOf((int) $quotation->status_id);
        if (! in_array($quotationStatus, self::QUOTATION_EXTENDABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_extend_quotation_status')],
            ]);
        }

        QuoteManagementRule::assertExpiredNotBeforeRequestDate(
            $expiredDate,
            (string) ($request->request_date ?? ''),
        );
        QuoteManagementRule::assertExpiredNotAfterRfqExpired(
            $expiredDate,
            (string) ($request->expired_date ?? ''),
        );

        $currentExpired = trim((string) ($quotation->expired_date ?? ''));
        $nextExpired = $expiredDate;
        if ($currentExpired === $nextExpired) {
            return;
        }

        DB::connection('procurement')->transaction(function () use ($quotationId, $requestId, $nextExpired, $currentExpired): void {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->lockForUpdate()->first();
            DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first();

            $this->quotationRepository->updateExpiredDateById($quotationId, $nextExpired);

            if ($currentExpired === '' || $nextExpired < $currentExpired) {
                $this->quotationRepository->clampEstimatedQuotationDatesNotAfterForQuotation(
                    $quotationId,
                    $nextExpired,
                    (int) ($this->authUser()->id ?? 0),
                    'clamp_to_quotation_expired',
                );
            }

            app(QuoteDeadlineMailService::class)->logChange(
                'quotation',
                $quotationId,
                $currentExpired !== '' ? $currentExpired : null,
                $nextExpired,
                (int) ($this->authUser()->id ?? 0),
                'expired_date',
                'extend_or_reduce_quotation',
            );
        });
    }

    public function cancelQuotationById(int $quotationId, string $cancelReason): void
    {
        $cancelReason = trim($cancelReason);
        if ($cancelReason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => [__('validation.fields.quotation_request.cancel_reason_required')],
            ]);
        }

        $quotation = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first();
        if ($quotation === null) {
            throw ValidationException::withMessages(['id' => [__('api.exceptions.model_not_found')]]);
        }

        $this->assertBuyerQuotationRfqNotExpired($quotationId);

        $requestId = (int) ($quotation->quotation_request_id ?? 0);
        $request = $this->requestService->findRequestById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->requestService->assertCanAccessRequest($this->authUser(), $request);

        $rfqStatus = (string) ($request->status ?? '');
        if (in_array($rfqStatus, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_cancel_quotation_rfq_status')],
            ]);
        }

        $quotationStatus = QuotationStatus::slugOf((int) $quotation->status_id);
        if (! in_array($quotationStatus, self::QUOTATION_CANCELLABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_cancel_quotation_status')],
            ]);
        }

        $this->requestService->assertNoActiveReviewBlockingBuyerMutation($requestId);

        $this->assertCanCancelQuotationWithoutOrphaningRfqLines($quotationId);

        DB::connection('procurement')->transaction(function () use ($quotationId, $cancelReason, $requestId): void {
            $this->requestService->lockRfqAndAssertNoActiveReview($requestId);
            DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first();
            $this->quotationRepository->cancelQuotationWithItems($quotationId, $cancelReason);
            $this->requestService->recalcRequestTree($requestId);
        });

        $this->notifyOnQuotationCancelled($quotationId, $cancelReason, (int) $this->authUser()->id);
    }

    /**
     * Danh sách sản phẩm của một quotation_request cho nhà cung cấp xem.
     * Kiểm tra quyền: supplier phải có ít nhất một báo giá trong request này.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listSupplierQuotationItems(int $quotationRequestId, int $customerId, array $params = []): array
    {
        abort_if(
            ! $this->quotationRepository->supplierHasAccessToRequest($quotationRequestId, $customerId),
            403,
            __('api.supplier_portal.no_customer_id')
        );

        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $search = ($s = trim((string) ($params['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        return $this->requestService->listEditItems($quotationRequestId, [
            'page' => $page, 'per_page' => $perPage,
            'search' => $search, 'sort' => $sort, 'order' => $order, 'filters' => $filters,
        ]);
    }

    private function assertBuyerCanReturnQuotationToSupplier(object $quotation): void
    {
        $quotationId = (int) ($quotation->id ?? 0);
        $requestId = (int) ($quotation->quotation_request_id ?? 0);
        abort_if($quotationId < 1 || $requestId < 1, 404, __('api.exceptions.model_not_found'));

        $this->requestService->assertCanAccessQuotationId($this->authUser(), $quotationId);

        $request = $this->requestService->findRequestById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $rfqStatus = (string) ($request->status ?? '');
        if (! in_array($rfqStatus, [
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ], true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_return_rfq_status')],
            ]);
        }

        $quotationStatus = QuotationStatus::slugOf((int) $quotation->status_id);
        if ($quotationStatus === QuotationStatus::SLUG_CANCELLED) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_return_cancelled')],
            ]);
        }

        if (! in_array($quotationStatus, [
            QuotationStatus::SLUG_PENDING_EVALUATION,
            QuotationStatus::SLUG_RESPONDED,
        ], true)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_return_status')],
            ]);
        }
    }

    private function assertCanCancelQuotationWithoutOrphaningRfqLines(int $quotationId): void
    {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);

        $requestItemIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->where('status_id', '!=', $cancelledId)
            ->distinct()
            ->pluck('quotation_request_item_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($requestItemIds as $requestItemId) {
            $rfqLine = DB::connection('procurement')->table('quotation_request_items')->where('id', $requestItemId)->first();
            if ($rfqLine === null) {
                continue;
            }

            if (QuotationStatus::slugOf((int) $rfqLine->status_id) === QuotationStatus::SLUG_CANCELLED) {
                continue;
            }

            $hasOtherActive = DB::connection('procurement')->table('quotation_items')
                ->where('quotation_request_item_id', $requestItemId)
                ->where('quotation_id', '!=', $quotationId)
                ->where('status_id', '!=', $cancelledId)
                ->exists();

            if (! $hasOtherActive) {
                throw ValidationException::withMessages([
                    'id' => [__('api.quotation_request.val_cancel_quotation_orphan_line')],
                ]);
            }
        }
    }

    /**
     * @param  list<int>  $itemIds
     * @return list<int> unlocked respondable item ids
     */
    private function filterRespondableUnlockedItemIds(
        int $quotationId,
        array $itemIds,
        ?string $rfqExpiredDate,
        ?string $quotationExpiredDate,
        string $quotationStatus,
    ): array {
        if ($itemIds === []) {
            return [];
        }

        $rows = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_items.quotation_id', $quotationId)
            ->whereIn('quotation_items.id', $itemIds)
            ->get([
                'quotation_items.id',
                'quotation_items.row_id_qr',
                'quotation_items.status_id',
            ]);

        $rowIdByItemId = [];
        $statusByItemId = [];
        $rowIds = [];
        foreach ($rows as $row) {
            $itemId = (int) $row->id;
            $statusByItemId[$itemId] = QuotationStatus::slugOf((int) $row->status_id);
            $rowId = QuotationRepository::normalizeRowIdQr($row->row_id_qr ?? null);
            if ($rowId !== '') {
                $rowIdByItemId[$itemId] = $rowId;
                $rowIds[$rowId] = true;
            }
        }

        $estimatedByRowId = [];
        if ($rowIds !== []) {
            $keys = array_keys($rowIds);
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            foreach (DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->whereRaw('CONVERT(VARCHAR(64), RowId) IN ('.$placeholders.')', $keys)
                ->selectRaw('CONVERT(VARCHAR(64), RowId) AS row_id, EstimatedQuotationDate AS estimated_quotation_date')
                ->get() as $detail) {
                $estimatedByRowId[trim((string) $detail->row_id)] = $detail->estimated_quotation_date;
            }
        }

        $unlocked = [];
        foreach ($itemIds as $itemId) {
            $itemId = (int) $itemId;
            $itemStatus = $statusByItemId[$itemId] ?? QuotationStatus::SLUG_PENDING_RESPONSE;
            $rowId = $rowIdByItemId[$itemId] ?? null;
            $raw = $rowId !== null ? ($estimatedByRowId[$rowId] ?? null) : null;
            if ($raw instanceof \DateTimeInterface) {
                $raw = $raw->format('Y-m-d');
            }
            if (QuoteManagementRule::canRespondToLine(
                $rfqExpiredDate,
                $quotationExpiredDate,
                $raw !== null ? (string) $raw : null,
                $quotationStatus,
                $itemStatus,
            )) {
                $unlocked[] = $itemId;
            }
        }

        return $unlocked;
    }

    /**
     * @deprecated use filterRespondableUnlockedItemIds
     * @param  list<int>  $itemIds
     * @return list<int>
     */
    private function findLineSoftLockedRespondableItemIds(int $quotationId, array $itemIds): array
    {
        $awaiting = $this->quotationRepository->findRespondableItemIds($quotationId);
        $ids = array_values(array_intersect($awaiting, $itemIds));
        $quotation = DB::connection('procurement')->table('quotations')
            ->join('quotation_requests', 'quotation_requests.id', '=', 'quotations.quotation_request_id')
            ->where('quotations.id', $quotationId)
            ->select([
                'quotations.status_id',
                'quotations.expired_date',
                'quotation_requests.expired_date as rfq_expired_date',
            ])
            ->first();
        if ($quotation === null) {
            return $ids;
        }
        $status = QuotationStatus::slugOf((int) $quotation->status_id);
        $unlocked = $this->filterRespondableUnlockedItemIds(
            $quotationId,
            $ids,
            isset($quotation->rfq_expired_date) ? (string) $quotation->rfq_expired_date : null,
            isset($quotation->expired_date) ? (string) $quotation->expired_date : null,
            $status,
        );

        return array_values(array_diff($ids, $unlocked));
    }

    public function assertSupplierOwnsQuotation(int $quotationId, int $customerId): void
    {
        abort_if($this->quotationRepository->findForSupplier($quotationId, $customerId) === null, 404, __('api.supplier_portal.quotation_not_found'));
    }

    /** Same conditions as submitting a reply. */
    public function assertSupplierCanEditQuotation(int $quotationId, int $customerId): void
    {
        $row = $this->quotationRepository->findForSupplier($quotationId, $customerId);
        abort_if($row === null, 404, __('api.supplier_portal.quotation_not_found'));
        $this->assertSupplierCanRespond((object) [
            'status' => $row['status'],
            'rfq_expired_date' => $row['quotation_request_expired_date'],
            'expired_date' => $row['expired_date'],
        ]);
    }

    private function assertSupplierCanRespond(object $quotation): void
    {
        $status = (string) ($quotation->status ?? '');
        if (! in_array($status, [
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ], true)) {
            throw ValidationException::withMessages([
                'items' => [__('api.supplier_portal.val_quotation_not_editable')],
            ]);
        }

        if (QuoteManagementRule::isSupplierResponseLocked(
            isset($quotation->rfq_expired_date) ? (string) $quotation->rfq_expired_date : null,
            isset($quotation->expired_date) ? (string) $quotation->expired_date : null,
            $status,
        )) {
            throw ValidationException::withMessages([
                'items' => [__('api.supplier_portal.val_quotation_locked')],
            ]);
        }
    }

    private function assertBuyerQuotationRfqNotExpired(int $quotationId): void
    {
        $requestId = (int) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('quotation_request_id') ?? 0);
        $request = $this->requestService->findRequestById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichQuotationListItems(array $items): array
    {
        $items = $this->appendResponseLockedMeta($items);
        $items = $this->currencyService->enrichQuotationItems($items);

        $items = $this->userRepository->hydrateRowsWithUserDisplayNames($items, [
            'person_in_charge_username' => 'person_in_charge_user_id',
        ]);

        return $this->userRepository->hydrateRowsWithUserLookupLabels($items, [
            'responder_username' => 'responder',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function appendResponseLockedMeta(array $items): array
    {
        $quotationIds = [];
        foreach ($items as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $quotationIds[] = $id;
            }
        }

        $progressByQuotationId = [];
        if ($quotationIds !== []) {
            $statusRows = DB::connection('procurement')->table('quotation_items')
                ->whereIn('quotation_id', array_values(array_unique($quotationIds)))
                ->get(['quotation_id', 'status_id']);

            $grouped = [];
            foreach ($statusRows as $statusRow) {
                $qid = (int) $statusRow->quotation_id;
                $grouped[$qid][] = QuotationStatus::slugOf((int) $statusRow->status_id);
            }
            foreach ($grouped as $qid => $statuses) {
                $progressByQuotationId[$qid] = QuoteManagementRule::resolveResponseProgress($statuses);
            }
        }

        foreach ($items as &$row) {
            $rfqExpired = $row['quotation_request_expired_date'] ?? $row['rfq_expired_date'] ?? null;
            $row['is_response_locked'] = QuoteManagementRule::isSupplierResponseLocked(
                isset($rfqExpired) ? (string) $rfqExpired : null,
                isset($row['expired_date']) ? (string) $row['expired_date'] : null,
                isset($row['status']) ? (string) $row['status'] : null,
            );
            $qid = (int) ($row['id'] ?? 0);
            if ($qid > 0) {
                $row['response_progress'] = $progressByQuotationId[$qid]
                    ?? QuoteManagementRule::LINE_RESPONSE_UNANSWERED;
            }
        }
        unset($row);

        return $items;
    }

    private function notifyInternalPersonInChargeOnRespond(int $quotationId, int $responderUserId): void
    {
        $ctx = $this->quotationRepository->findMailContext($quotationId, withPersonInCharge: true);
        if ($ctx === null) {
            return;
        }

        $picUserId = (int) ($ctx['person_in_charge_user_id'] ?? 0);
        if ($picUserId <= 0) {
            return;
        }

        $email = $this->mailService->resolveRecipientByUserId($picUserId);
        if ($email === null) {
            return;
        }

        $this->sendQuoteMail(
            $email,
            new QuotationRespondedInternalNotification(
                ($ctx['request_code'] ?? '') !== '' ? $ctx['request_code'] : '—',
                ($ctx['code'] ?? '') !== '' ? $ctx['code'] : '—',
                $this->quoteMailLocaleForUser($picUserId),
                $this->quoteFrontendUrl('pmsx_quotation_requests'),
                $this->quoteUsername($responderUserId),
            ),
            'quotation_responded_internal_mail_failed',
            ['quotation_id' => $quotationId, 'person_in_charge_user_id' => $picUserId],
            $this->mailService->resolveCcExcludingToUser(
                (int) ($ctx['created_by_user_id'] ?? 0),
                $picUserId,
            ),
        );
    }

    private function isActiveSupplierUserOfCustomer(int $userId, int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        return $this->supplierAccess->isActiveSupplierOfCustomer($userId, $customerId);
    }

    /**
     * @param  list<int>  $customerIds
     */
    private function querySupplierUserRecipients(array $customerIds): Collection
    {
        $customerIds = array_values(array_filter(array_map(static fn ($id) => (int) $id, $customerIds), static fn ($id) => $id > 0));
        if ($customerIds === []) {
            return collect();
        }

        return $this->userRepository->supplierRecipientRows($customerIds);
    }

    /** @deprecated Dùng querySupplierUserRecipients */
    private function querySupplierManagerRecipients(array $customerIds): Collection
    {
        return $this->querySupplierUserRecipients($customerIds);
    }

    private function notifySupplierQuotationMilestone(
        int $quotationId,
        string $mailKey,
        int $actorUserId,
        string $logKey,
        ?string $expiredDate = null,
        bool $includeManagers = false,
        ?string $cancelReason = null,
    ): void {
        $ctx = $this->quotationRepository->findMailContext($quotationId);
        if ($ctx === null) {
            return;
        }

        $row = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first();
        if ($row === null) {
            return;
        }

        $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
        $customerId = (int) ($this->quotationRepository->mapBizDocFields([$bizDocId])[$bizDocId]['customer_id'] ?? 0);
        $requestCode = ($ctx['request_code'] ?? '') !== '' ? $ctx['request_code'] : '—';
        $quotationCode = ($ctx['code'] ?? '') !== '' ? $ctx['code'] : '—';
        $listUrl = $this->quoteFrontendUrl('supplier_quotations');
        $actorUsername = $actorUserId > 0 ? $this->quoteUsername($actorUserId) : '—';
        $lineExpired = $expiredDate ?? trim((string) ($row->expired_date ?? ''));
        $lineExpired = $lineExpired !== '' ? $lineExpired : null;

        $notifiedEmails = [];

        foreach ($this->resolveSupplierQuotationRecipientUserIds($quotationId, $customerId, $includeManagers) as $userId) {
            $email = $this->mailService->resolveRecipientByUserId($userId);
            if ($email === null || isset($notifiedEmails[$email])) {
                continue;
            }

            $this->sendQuoteMail(
                $email,
                new QuotationSupplierMilestoneNotification(
                    $mailKey,
                    $requestCode,
                    $quotationCode,
                    $this->quoteMailLocaleForUser($userId),
                    $listUrl,
                    $actorUsername,
                    $lineExpired,
                    $cancelReason,
                ),
                $logKey,
                ['quotation_id' => $quotationId, 'user_id' => $userId, 'mail_key' => $mailKey],
            );
            $notifiedEmails[$email] = true;
        }
    }

    /**
     * @return list<int>
     */
    private function resolveSupplierQuotationRecipientUserIds(
        int $quotationId,
        int $customerId,
        bool $includeManagers,
    ): array {
        $quoterId = (int) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('responder') ?? 0);
        $userIds = [];

        if ($quoterId > 0 && $this->isActiveSupplierUserOfCustomer($quoterId, $customerId)) {
            $userIds[] = $quoterId;
        }

        if ($userIds === [] || $includeManagers) {
            foreach ($this->querySupplierManagerRecipients([$customerId]) as $manager) {
                $userIds[] = (int) $manager->id;
            }
        }

        return array_values(array_unique(array_filter($userIds, static fn ($id) => $id > 0)));
    }

    private function notifyOnQuotationReturned(int $quotationId, int $actorUserId): void
    {
        $this->notifySupplierQuotationMilestone(
            $quotationId,
            'quotation_returned_to_quoter',
            $actorUserId,
            'quotation_returned_to_quoter_mail_failed',
            includeManagers: true,
        );
    }

    /**
     * @param  list<int>  $quotationIds
     */
    private function notifyOnQuotationCancelled(int $quotationId, string $cancelReason, int $actorUserId): void
    {
        $this->notifySupplierQuotationMilestone(
            $quotationId,
            'quotation_cancelled',
            $actorUserId,
            'quotation_cancelled_mail_failed',
            cancelReason: trim($cancelReason),
        );
    }

    private function quoteFrontendUrl(string $pathKey): string
    {
        $paths = config('app.frontend_paths', []);
        $arr = is_array($paths) ? $paths : [];
        $path = is_string($arr[$pathKey] ?? null) ? $arr[$pathKey] : '';

        return rtrim((string) config('app.procurement_url', config('app.url')), '/').$path;
    }

    private function quoteMailLocale(?string $locale): string
    {
        return in_array($locale, ['en', 'vi'], true) ? $locale : 'vi';
    }

    private function quoteMailLocaleForUser(int $userId): string
    {
        $raw = app(\App\Services\AuthIdentityClient::class)->call('user_language', ['id' => $userId]);

        return $this->quoteMailLocale(is_string($raw) ? $raw : null);
    }

    private function quoteUsername(int $userId): string
    {
        $name = trim((string) (app(\App\Services\AuthIdentityClient::class)->call('username_by_id', ['id' => $userId]) ?? ''));

        return $name !== '' ? $name : '—';
    }

    private function sendQuoteMail(
        string|array $to,
        Notification $notification,
        string $logKey,
        array $logContext = [],
        string|array $cc = [],
    ): void {
        try {
            $this->mailService->queue($to, $notification, $logKey, $logContext, $cc);
        } catch (Throwable) {
            
        }
    }

    private function authUser(): User
    {
        return $this->requestService->authUser();
    }
}
