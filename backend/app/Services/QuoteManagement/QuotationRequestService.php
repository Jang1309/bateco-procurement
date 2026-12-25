<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Notifications\QuoteManagement\QuotationAssignedNotification;
use App\Notifications\QuoteManagement\QuotationSentToSupplierNotification;
use App\Notifications\QuoteManagement\QuotationSupplierMilestoneNotification;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Repositories\QuoteManagement\QuotationRequestRepository;
use App\Repositories\QuoteManagement\QuotationReviewRepository;
use App\Repositories\RequestInquiryRepository;
use App\Repositories\UserRepository;
use App\Rules\QuoteManagementRule;
use App\Services\CurrencyService;
use App\Services\LookupService;
use App\Services\MailService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuotationRequestService
{
    private const LIST_MIN_SEARCH_LEN = 2;

    private const BRAVO_CONNECTION = 'bravo';

    private const BRAVO_DEFAULT_BRANCH_CODE = 'A01';

    private const BRAVO_QUOTATION_REQUEST_DOC_CODE = 'QR';

    private const BRAVO_REQUEST_INQUIRY_DOC_CODE = 'PR';

    private const BRAVO_SUPPLIER_SELECTION_DOC_CODE = 'QC';

    private const BRAVO_DEFAULT_CURRENCY_CODE = 'VND';

    private const BRAVO_DEFAULT_EXCHANGE_RATE = 1;

    private const RFQ_CODE_PREFIX = 'RFQ';

    private const STEP_ONE_COUNT_TTL = 60;

    private const STEP_ONE_SORTABLE_COLUMNS = [
        'project_code' => 'B30BizDoc.DocNo',
        'item_name' => 'B20Item.Name',
        'original_amount' => 'SUM(B30BizDocDetail.OriginalAmount9)',
        'quantity' => 'SUM(B30BizDocDetail.Quantity9)',
        'estimated_quotation_date' => 'MIN(B30BizDocDetail.EstimatedQuotationDate)',
    ];

    private const STEP_ONE_FILTER_COLUMNS = [
        'project_code' => 'B30BizDoc.DocNo',
        'item_name' => 'B20Item.Name',
        'unit' => 'B30BizDocDetail.Unit',
        'quantity' => 'SUM(B30BizDocDetail.Quantity9)',
        'original_amount' => 'SUM(B30BizDocDetail.OriginalAmount9)',
        'estimated_quotation_date' => 'MIN(B30BizDocDetail.EstimatedQuotationDate)',
    ];

    private const EDIT_ITEMS_SORTABLE_COLUMNS = [
        'project_code', 'item_code', 'item_name', 'project_name', 'customer_name', 'request_description',
        'specifications', 'unit', 'quantity', 'original_amount', 'estimated_quotation_date',
        'created_at', 'updated_at',
    ];

    private const RFQ_HEADER_EDIT_STATUSES = [
        QuotationStatus::SLUG_DRAFT,
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    private const RFQ_FULL_EDIT_STATUSES = [QuotationStatus::SLUG_DRAFT];

    private const RFQ_SUPPLIER_ADD_STATUSES = [
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    private const RFQ_CANCELLABLE_STATUSES = [
        QuotationStatus::SLUG_DRAFT,
        QuotationStatus::SLUG_PENDING_RESPONSE,
        QuotationStatus::SLUG_PENDING_EVALUATION,
    ];

    private const SENDABLE_STATUSES = [QuotationStatus::SLUG_DRAFT];

    public function __construct(
        private readonly QuotationRequestRepository $quotationRequestRepository,
        private readonly QuotationRepository $quotationRepository,
        private readonly MailService $mailService,
        private readonly CurrencyService $currencyService,
        private readonly UserRepository $userRepository,
        private readonly InternalQuoteAccessService $accessService,
        private readonly QuoteDeadlineMailService $deadlineMailService,
    ) {}

    public function list(array $params = []): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $search = ($s = trim((string) ($params['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $status = isset($params['status']) ? (string) $params['status'] : null;
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        $keys = $this->quotationRequestRepository->listColumnKeys();
        $query = clone $this->quotationRequestRepository->listBaseQuery();
        $countQ = clone $this->quotationRequestRepository->listBaseQuery();

        $this->quotationRequestRepository->applyListGlobalSearch($query, $search, self::LIST_MIN_SEARCH_LEN);
        $this->quotationRequestRepository->applyListGlobalSearch($countQ, $search, self::LIST_MIN_SEARCH_LEN);

        if ($status !== null && $status !== '') {
            $statusId = QuotationStatus::idOf($status);
            $query->where('quotation_requests.status_id', $statusId);
            $countQ->where('quotation_requests.status_id', $statusId);
        }

        $this->quotationRequestRepository->applyListFilters($query, $filters, $keys);
        $this->quotationRequestRepository->applyListFilters($countQ, $filters, $keys);

        $sourceCode = $filters['source_codes']['filter'] ?? null;
        $sourceCode = is_scalar($sourceCode) ? trim((string) $sourceCode) : '';
        if ($sourceCode !== '') {
            $matchingIds = $this->requestIdsForSourceCode($sourceCode);
            $query->whereIntegerInRaw('quotation_requests.id', $matchingIds);
            $countQ->whereIntegerInRaw('quotation_requests.id', $matchingIds);
        }

        $actor = $this->authUser();
        $this->accessService->applyRfqScope($query, $actor);
        $this->accessService->applyRfqScope($countQ, $actor);

        $total = (int) $countQ->count();

        $this->quotationRequestRepository->applyListSort($query, $sort, $order);
        $items = $this->quotationRequestRepository->fetchListPage($query, ($page - 1) * $perPage, $perPage);

        $items = $this->userRepository->hydrateRowsWithUserDisplayNames($items, [
            'created_by_username' => 'created_by_user_id',
            'person_in_charge_username' => 'person_in_charge_user_id',
        ]);

        $requestIds = array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            $items
        )));
        $readyToSendIds = array_fill_keys(
            $this->quotationRequestRepository->filterRequestIdsReadyToSend($requestIds),
            true
        );
        $completeReadyIds = array_fill_keys(
            $this->filterRequestIdsReadyToComplete($requestIds),
            true
        );
        $sources = $this->sourcesForRequests($requestIds);
        $items = array_map(function (array $row) use ($readyToSendIds, $completeReadyIds, $actor, $sources): array {
            $id = (int) ($row['id'] ?? 0);
            $row['source_types'] = $sources[$id]['types'] ?? [];
            $row['source_codes'] = $sources[$id]['codes'] ?? [];
            $row['can_send'] = isset($readyToSendIds[$id]);
            $row['can_complete'] = isset($completeReadyIds[$id]);
            $row['permissions'] = $this->accessService->buildRfqListPermissions($actor, $row);

            return $row;
        }, $items);

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Which Bravo PRs (kind and DocNo) each RFQ's lines come from.
     * Not stored on the RFQ, so it is read from the lines' source RowIds, one Bravo query per page.
     *
     * @param  list<int>  $requestIds
     * @return array<int, array{types: list<string>, codes: list<string>}> keyed by request id
     */
    private function sourcesForRequests(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }
        try {
            return $this->loadSources($requestIds);
        } catch (\Throwable $e) {
            // The source columns are informational; the RFQ list must still load without Bravo.
            Log::warning('rfq_list_source_types_failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * shortcut: reads the source of every RFQ line, store the PR code on the line once there are tens of thousands.
     *
     * @return list<int>
     */
    private function requestIdsForSourceCode(string $text): array
    {
        try {
            return self::requestIdsMatchingSourceCode($this->loadSources(), $text);
        } catch (\Throwable $e) {
            // An empty or unfiltered list would look like a real answer.
            Log::error('rfq_list_source_filter_failed', ['error' => $e->getMessage()]);
            abort(503, __('api.quotation_request.source_filter_unavailable'));
        }
    }

    /**
     * @param  array<int, array{types: list<string>, codes: list<string>}>  $sources
     * @return list<int>
     */
    public static function requestIdsMatchingSourceCode(array $sources, string $text): array
    {
        return array_keys(array_filter($sources, static function (array $source) use ($text): bool {
            foreach ($source['codes'] as $code) {
                if (mb_stripos($code, $text) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<int>|null  $requestIds  null = every RFQ
     * @return array<int, array{types: list<string>, codes: list<string>}> keyed by request id
     */
    private function loadSources(?array $requestIds = null): array
    {
        $lines = [];
        foreach (DB::connection('procurement')->table('quotation_request_items')
            ->when($requestIds !== null, static fn ($q) => $q->whereIn('quotation_request_id', $requestIds))
            ->get(['quotation_request_id', 'arr_row_id_pr']) as $line) {
            foreach ($this->normalizeRowIds($line->arr_row_id_pr ?? []) as $rowId) {
                $lines[] = ['request_id' => (int) $line->quotation_request_id, 'row_id' => $rowId];
            }
        }

        $docs = [];
        // SQL Server allows ~2100 parameters per query.
        foreach (array_chunk(array_values(array_unique(array_column($lines, 'row_id'))), 1000) as $chunk) {
            $rows = DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
                // RowId is VARCHAR; PDO sends NVARCHAR, which would force a full scan instead of an index seek.
                ->whereRaw('B30BizDocDetail.RowId IN ('.implode(',', array_fill(0, count($chunk), 'CAST(? AS VARCHAR(64))')).')', $chunk)
                ->selectRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id, B30BizDoc.DocNo AS doc_no, CAST(B30BizDoc.PurHH AS INT) AS pur_hh, CAST(B30BizDoc.PurTT AS INT) AS pur_tt, CAST(B30BizDoc.PurNL AS INT) AS pur_nl')
                ->get();
            foreach ($rows as $row) {
                $docs[strtoupper(trim((string) $row->row_id))] = (array) $row;
            }
        }

        return self::sourcesFromLines($lines, $docs);
    }

    /**
     * @param  list<array{request_id: int, row_id: string}>  $lines
     * @param  array<string, array<string, mixed>>  $docsByRowId  upper-case RowId => doc_no / pur_hh / pur_tt / pur_nl
     * @return array<int, array{types: list<string>, codes: list<string>}>
     */
    public static function sourcesFromLines(array $lines, array $docsByRowId): array
    {
        $types = [];
        $codes = [];
        foreach ($lines as $line) {
            $doc = $docsByRowId[strtoupper(trim($line['row_id']))] ?? null;
            if ($doc === null) {
                continue;
            }
            $id = $line['request_id'];
            $types[$id][\App\Support\PrDocumentType::tryFromRow($doc)?->value ?? ''] = true;
            $codes[$id][] = trim((string) ($doc['doc_no'] ?? ''));
        }

        $order = array_map(static fn ($case): string => $case->value, \App\Support\PrDocumentType::cases());

        $sources = [];
        foreach ($codes as $id => $docNos) {
            $docNos = array_values(array_unique(array_filter($docNos, static fn (string $code): bool => $code !== '')));
            sort($docNos);
            $sources[$id] = [
                'types' => array_values(array_filter($order, static fn (string $value): bool => isset($types[$id][$value]))),
                'codes' => $docNos,
            ];
        }

        return $sources;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listStepOneSource(array $params = []): array
    {
        $page = (int) ($params['page'] ?? 1);
        $perPage = (int) ($params['per_page'] ?? 50);
        $itemGroupCodes = is_array($params['item_group_codes'] ?? null) ? array_values(array_map('strval', $params['item_group_codes'])) : [];
        $manufacturerCodes = is_array($params['manufacturer_codes'] ?? null) ? array_values(array_map('strval', $params['manufacturer_codes'])) : [];
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $startDate = (string) ($params['start_date'] ?? '');
        $endDate = (string) ($params['end_date'] ?? '');

        $usedRowIds = $this->collectUsedRowIds();

        $base = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
            ->leftJoin(DB::raw('B20Product WITH (NOLOCK)'), 'B30BizDocDetail.ProductId', '=', 'B20Product.Id')
            ->selectRaw("
                B30BizDoc.DocNo                              AS project_code,
                B30BizDocDetail.Specifications               AS specifications,
                B20Item.code                                 AS item_code,
                B20Item.Name                                 AS item_name,
                B30BizDocDetail.Unit                         AS unit,
                STRING_AGG(CONVERT(VARCHAR(MAX), CONVERT(VARCHAR(64), B30BizDocDetail.RowId)), ',') AS arr_row_id_pr,
                SUM(B30BizDocDetail.OriginalAmount9)         AS original_amount,
                SUM(B30BizDocDetail.Quantity9)               AS quantity,
                MIN(B30BizDocDetail.EstimatedQuotationDate)  AS estimated_quotation_date,
                MAX(B30BizDocDetail.EstimatedTimeDelivery)   AS estimated_time_delivery,
                MAX(B30BizDocDetail.Remark)                  AS remark,
                MAX(B20Product.Name)                         AS project_name,
                MAX(B30BizDocDetail.CurrentQuantity)         AS current_quantity
            ")
            ->groupByRaw('B30BizDoc.DocNo, B30BizDocDetail.Specifications, B20Item.code, B20Item.Name, B30BizDocDetail.Unit')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', '=', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) { $q->where('B30BizDoc.PurHH', 1)->orWhere('B30BizDoc.PurTT', 1)->orWhere('B30BizDoc.PurNL', 1); })
            ->where('B30BizDoc.IsActive', '=', 1)
            ->whereBetween('B30BizDoc.DocDate', [$startDate, $endDate])
            ->whereIn('B30BizDoc.DocStatus', RequestInquiryRepository::DOC_STATUSES_QUOTABLE);

        if ($itemGroupCodes !== []) {
            $base->whereIn('B20ItemGroup.code', $itemGroupCodes);
        }
        if ($manufacturerCodes !== []) {
            $base->whereIn('B20Item.manufacturerCode', $manufacturerCodes);
        }
        if ($usedRowIds !== []) {
            $placeholders = implode(',', array_fill(0, count($usedRowIds), '?'));
            $base->havingRaw(
                'SUM(CASE WHEN CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.') THEN 1 ELSE 0 END) = 0',
                $usedRowIds
            );
        }

        $this->applyStepOneFilters($base, $filters);

        $query = clone $base;

        $countKey = 'batching_step1:count:'.md5(serialize([
            $itemGroupCodes, $manufacturerCodes, $filters, $startDate, $endDate,
            $usedRowIds !== [] ? md5(implode('|', $usedRowIds)) : '',
        ]));
        $total = (int) Cache::remember($countKey, self::STEP_ONE_COUNT_TTL, fn () => $this->countGrouped(clone $base));

        if ($sort !== null && isset(self::STEP_ONE_SORTABLE_COLUMNS[$sort])) {
            $query->orderByRaw(self::STEP_ONE_SORTABLE_COLUMNS[$sort].' '.($order === 'desc' ? 'desc' : 'asc'));
        } else {
            $query->orderByRaw('(SELECT NULL)');
        }

        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return [
            'items' => $rows->map(function ($r) {
                $item = (array) $r;
                $item['arr_row_id_pr'] = $this->normalizeRowIds($item['arr_row_id_pr'] ?? []);

                return $item;
            })->all(),
            'total' => $total,
        ];
    }

    /**
     * Gom sản phẩm của 1 PR doc (theo BizDocId) thành các dòng `quotation_request_items` — cùng cách
     * nhóm với `listStepOneSource()` (theo DocNo + Specifications + item_code + item_name + Unit),
     * nhưng chỉ trong phạm vi 1 BizDocId (không cần start/end date) — dùng cho job tự động
     * `request-inquiry:create-quotation-requests`. Loại trừ RowId đã được dùng ở request khác.
     *
     * @return list<array{arr_row_id_pr: list<string>}>
     */
    public function fetchGroupableItemsForBizDoc(string $bizDocId): array
    {
        $usedRowIds = $this->collectUsedRowIds();

        $query = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->selectRaw('
                STRING_AGG(CONVERT(VARCHAR(MAX), CONVERT(VARCHAR(64), B30BizDocDetail.RowId)), \',\') AS arr_row_id_pr
            ')
            ->groupByRaw('B30BizDoc.DocNo, B30BizDocDetail.Specifications, B20Item.code, B20Item.Name, B30BizDocDetail.Unit')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', '=', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) { $q->where('B30BizDoc.PurHH', 1)->orWhere('B30BizDoc.PurTT', 1)->orWhere('B30BizDoc.PurNL', 1); })
            ->where('B30BizDoc.IsActive', '=', 1)
            ->whereIn('B30BizDoc.DocStatus', RequestInquiryRepository::DOC_STATUSES_QUOTABLE)
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.BizDocId) = ?', [$bizDocId]);

        if ($usedRowIds !== []) {
            $placeholders = implode(',', array_fill(0, count($usedRowIds), '?'));
            $query->havingRaw(
                'SUM(CASE WHEN CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.') THEN 1 ELSE 0 END) = 0',
                $usedRowIds
            );
        }

        return $query->get()
            ->map(fn ($r) => ['arr_row_id_pr' => $this->normalizeRowIds($r->arr_row_id_pr ?? [])])
            ->filter(fn (array $row) => $row['arr_row_id_pr'] !== [])
            ->values()
            ->all();
    }

    /**
     * Tạo nhiều `quotation_request` cho job tự động `pr-document:create-quotation-requests` —
     * KHÔNG dùng `createMany()`/`assertValidRequestItems()` vì job này CỐ Ý cho phép cùng RowId xuất
     * hiện ở nhiều `quotation_request` khác nhau (1 PR doc có N người phụ trách mua hàng → N yêu cầu
     * báo giá, mỗi cái có đầy đủ cùng danh sách sản phẩm — theo đúng yêu cầu nghiệp vụ).
     *
     * @param  list<array{person_in_charge_user_id: int, created_by_user_id: int, items: list<array{arr_row_id_pr: list<string>}>}>  $payloads
     * @return list<array<string, mixed>>
     */
    public function createManyForAutoPrDocument(
        array $payloads,
        int $createdByUserId,
        ?\App\Support\PrDocumentType $sourceType = null,
    ): array {
        if ($payloads === []) {
            return [];
        }

        $result = DB::connection('procurement')->transaction(function () use ($payloads): array {
            $prefix = $this->quotationRequestCodePrefix();
            $nextSequence = $this->peekNextQuotationRequestSequence($prefix);
            $created = [];
            foreach ($payloads as $payload) {
                $payload['code'] = $this->formatQuotationRequestCode($prefix, $nextSequence);
                $nextSequence++;
                $created[] = $this->persistOne($payload);
            }

            return $created;
        });

        $this->markPrRowsQuoted($payloads);
        $ids = collect($result)->pluck('id')->all();
        $created = $this->hydrateRequestsWithRelations($ids);
        $this->notifyAssigneesByBravoEmail($created, $createdByUserId, $sourceType);

        return $created;
    }

    /** @deprecated Use createManyForAutoPrDocument() */
    public function createManyForAutoRequestInquiry(array $payloads, int $createdByUserId): array
    {
        return $this->createManyForAutoPrDocument($payloads, $createdByUserId);
    }

    /**
     * @return array{
     *   quotation_request: array<string, mixed>,
     *   quotation_request_items: list<array<string, mixed>>
     * }
     */
    public function editData(int $id): array
    {
        $bundle = $this->quotationRequestRepository->findForEdit($id);
        abort_if($bundle === null, 404, __('api.quotation_request.not_found'));

        $this->accessService->assertCanAccessRfq($this->authUser(), (object) $bundle['request']);

        $data = $bundle['request'];
        $items = $bundle['items'];

        $data['request_date'] = $data['request_date'] !== null ? (string) $data['request_date'] : '';
        $data['expired_date'] = $data['expired_date'] !== null ? (string) $data['expired_date'] : '';
        // Buyer never manual-completes: Review approve (has quotes) or RFQ cancel (no quotes).
        $data['can_complete'] = false;
        $data['permissions'] = $this->accessService->buildRfqListPermissions($this->authUser(), $data);

        $data = $this->userRepository->hydrateRowWithUserLookupLabel($data, 'created_by_username', 'created_by_user_id');
        $data = $this->userRepository->hydrateRowWithUserDisplayName($data, 'person_in_charge_username', 'person_in_charge_user_id');

        $items = $this->mergeHydratedFieldsIntoRequestItemRows($items);

        return ['quotation_request' => $data, 'quotation_request_items' => $items];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listEditItems(int $id, array $params = []): array
    {
        $this->accessService->assertCanAccessRfqId($this->authUser(), $id);

        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $search = ($s = trim((string) ($params['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        [$itemStatusSelect, $itemStatusLabelSelect] = QuotationStatus::selectSqlFragments('qris');

        $baseItems = DB::connection('procurement')->table('quotation_request_items as qri')
            ->join('quotation_statuses as qris', 'qris.id', '=', 'qri.status_id')
            ->where('qri.quotation_request_id', $id)
            ->select([
                'qri.id',
                'qri.quotation_request_id',
                'qri.arr_row_id_pr',
                'qri.status_id',
                'qri.cancel_reason',
                'qri.created_at',
                'qri.updated_at',
            ])
            ->selectRaw($itemStatusSelect)
            ->selectRaw($itemStatusLabelSelect)
            ->orderBy('qri.id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $items = $this->mergeHydratedFieldsIntoRequestItemRows($baseItems);

        $searchableFields = [
            'project_code', 'item_group_code', 'item_group_name', 'item_code', 'item_name', 'specifications', 'unit',
        ];
        $items = $this->applyHydratedItemSearch($items, $search, $searchableFields);
        $items = $this->applyHydratedItemFilters($items, $filters, self::EDIT_ITEMS_SORTABLE_COLUMNS);
        $items = $this->applyHydratedItemSort($items, $sort, $order, self::EDIT_ITEMS_SORTABLE_COLUMNS);

        $sendStatus = $filters['send_status']['type'] ?? null;
        if (in_array($sendStatus, ['unassigned', 'assigned', 'sent'], true)) {
            // The UI sends assigned_item_ids so unsaved assignments count too.
            $assignedIds = array_key_exists('assigned_item_ids', $params)
                ? array_map('intval', explode(',', (string) $params['assigned_item_ids']))
                : array_keys($this->quotationRepository->groupSuppliersByItemIds(array_map('intval', array_column($items, 'id'))));
            $items = self::filterItemsBySendStatus($items, $sendStatus, $assignedIds);
        }

        $paginated = $this->paginateHydratedItems($items, $page, $perPage);
        $items = $paginated['items'];
        $total = $paginated['total'];

        $itemIds = array_map('intval', array_column($items, 'id'));
        $suppliersByItem = $this->quotationRepository->groupSuppliersByItemIds($itemIds);
        $items = array_map(function (array $item) use ($suppliersByItem): array {
            $item['arr_company_code'] = $suppliersByItem[(int) $item['id']] ?? [];

            return $item;
        }, $items);

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Mirrors editItemSendStatus() in useQuotationRequestPage.ts.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  list<int>  $assignedIds
     * @return list<array<string, mixed>>
     */
    public static function filterItemsBySendStatus(array $items, string $sendStatus, array $assignedIds): array
    {
        $assigned = array_fill_keys($assignedIds, true);

        return array_values(array_filter($items, static function (array $item) use ($sendStatus, $assigned): bool {
            if ($item['status'] === QuotationStatus::SLUG_CANCELLED) {
                return false;
            }
            if (! isset($assigned[(int) $item['id']])) {
                return $sendStatus === 'unassigned';
            }

            return $sendStatus === ($item['status'] === QuotationStatus::SLUG_DRAFT ? 'assigned' : 'sent');
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawRequests  validated from StepTwoRequest
     * @return list<array<string, mixed>>
     */
    public function createManyFromRequests(array $rawRequests, int $authUserId): array
    {

        $grouped = [];
        foreach ($rawRequests as $item) {
            $assigneeId = (int) ($item['person_in_charge_user_id'] ?? 0);
            if ($assigneeId <= 0) {
                continue;
            }
            if (! isset($grouped[$assigneeId])) {
                $grouped[$assigneeId] = [
                    'person_in_charge_user_id' => $assigneeId,
                    'created_by_user_id' => $authUserId,
                    'items' => [],
                ];
            }
            $grouped[$assigneeId]['items'] = array_values(array_merge(
                $grouped[$assigneeId]['items'],
                is_array($item['items'] ?? null) ? $item['items'] : []
            ));
        }

        $created = $this->createMany(array_values($grouped));
        $this->notifyAssigneesByBravoEmail($created, $authUserId);

        return $created;
    }

    /**
     * Gửi email thông báo cho người phụ trách nội bộ khi Bravo (B20Employee) đã có email.
     *
     * @param  list<array<string, mixed>>  $created
     */
    /**
     * @param  list<array<string, mixed>>  $created
     */
    private function notifyAssigneesByBravoEmail(
        array $created,
        int $createdByUserId,
        ?\App\Support\PrDocumentType $sourceType = null,
    ): void {
        if ($created === []) {
            return;
        }

        $createdByUsername = trim((string) ($this->userRepository->resolveDisplayNameById($createdByUserId) ?? ''));
        $resolvedType = $sourceType ?? $this->resolvePrDocumentTypeFromCreatedRequests($created);

        $byAssignee = [];
        foreach ($created as $request) {
            $assigneeId = (int) ($request['person_in_charge_user_id'] ?? 0);
            if ($assigneeId <= 0) {
                continue;
            }
            $code = trim((string) ($request['code'] ?? ''));
            $byAssignee[$assigneeId] ??= [];
            if ($code !== '') {
                $byAssignee[$assigneeId][] = $code;
            }
        }

        if ($byAssignee === []) {
            return;
        }

        $listUrl = $this->quoteFrontendUrl('pmsx_quotation_requests');

        foreach ($byAssignee as $assigneeId => $codes) {
            if ((int) $assigneeId === $createdByUserId) {
                continue;
            }

            $email = $this->mailService->resolveRecipientByUserId((int) $assigneeId);
            if ($email === null) {
                continue;
            }

            $this->sendQuoteMail(
                $email,
                new QuotationAssignedNotification(
                    $codes,
                    $this->quoteMailLocaleForUser((int) $assigneeId),
                    $listUrl,
                    $createdByUsername !== '' ? $createdByUsername : '—',
                    $resolvedType,
                ),
                'quotation_assigned_mail_failed',
                ['assignee_user_id' => $assigneeId, 'codes' => $codes],
                $this->mailService->resolveCcExcludingToUser($createdByUserId, (int) $assigneeId),
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function createMany(array $payloads): array
    {
        $allItems = [];
        foreach ($payloads as $payload) {
            foreach (is_array($payload['items'] ?? null) ? $payload['items'] : [] as $item) {
                $allItems[] = $item;
            }
        }
        $this->assertValidRequestItems($allItems);

        $result = DB::connection('procurement')->transaction(function () use ($payloads): array {
            $prefix = $this->quotationRequestCodePrefix();
            $nextSequence = $this->peekNextQuotationRequestSequence($prefix);
            $created = [];
            foreach ($payloads as $payload) {
                $payload['code'] = $this->formatQuotationRequestCode($prefix, $nextSequence);
                $nextSequence++;
                $created[] = $this->persistOne($payload);
            }

            return $created;
        });

        $this->markPrRowsQuoted($payloads);
        $ids = collect($result)->pluck('id')->all();

        return $this->hydrateRequestsWithRelations($ids);
    }

    /**
     * Dòng PR vừa vào yêu cầu báo giá → Đã hoàn thiện; đầu phiếu lên Đã hoàn thiện khi mọi dòng đã hoàn thiện.
     * Chạy sau khi RFQ đã commit: lỗi ở đây chỉ ghi log, lần sync sau (quét 5s / mở chi tiết) sẽ tính lại dòng.
     *
     * @param  list<array{items?: list<array{arr_row_id_pr?: mixed}>}>  $payloads
     */
    private function markPrRowsQuoted(array $payloads): void
    {
        $rowIds = [];
        foreach ($payloads as $payload) {
            foreach (is_array($payload['items'] ?? null) ? $payload['items'] : [] as $item) {
                array_push($rowIds, ...$this->normalizeRowIds($item['arr_row_id_pr'] ?? []));
            }
        }
        if ($rowIds === []) {
            return;
        }

        try {
            $completed = app(RequestInquiryRepository::class)->markRowsQuoted($rowIds);
            if ($completed !== []) {
                Log::info('pr_document_header_completed_by_rfq', ['biz_doc_ids' => $completed]);
            }
        } catch (Throwable $e) {
            Log::warning('pr_document_mark_rows_quoted_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * PR lines leaving an RFQ (cancel/delete) fall back to their header status; the 5s scan won't notice since the PR itself is unchanged.
     *
     * @param  list<int>  $requestItemIds
     * @return list<string>
     */
    private function prRowIdsOfRequestItems(array $requestItemIds = [], ?int $requestId = null): array
    {
        $query = DB::connection('procurement')->table('quotation_request_items');
        $requestId !== null ? $query->where('quotation_request_id', $requestId) : $query->whereIn('id', $requestItemIds);

        $rowIds = [];
        foreach ($query->pluck('arr_row_id_pr') as $json) {
            array_push($rowIds, ...$this->normalizeRowIds(json_decode((string) $json, true) ?? []));
        }

        return $rowIds;
    }

    /**
     * @param  list<string>  $rowIds
     */
    private function resyncPrRows(array $rowIds): void
    {
        if ($rowIds === []) {
            return;
        }
        try {
            app(RequestInquiryRepository::class)->syncDetailsForRowIds($rowIds);
        } catch (Throwable $e) {
            Log::warning('pr_document_resync_rows_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateOne(array $payload): array
    {
        $id = (int) ($payload['id'] ?? 0);

        $request = $this->quotationRequestRepository->findById($id);
        abort_if($request === null, 404, __('api.quotation_request.not_found'));

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        if ((string) $request->status !== QuotationStatus::SLUG_DRAFT) {
            QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);
        }

        $requestStatus = (string) $request->status;
        $hasQuotationsPayload = is_array($payload['quotations'] ?? null);
        $canEditHeader = in_array($requestStatus, self::RFQ_HEADER_EDIT_STATUSES, true);
        $canFullSync = in_array($requestStatus, self::RFQ_FULL_EDIT_STATUSES, true);
        $canAddSuppliers = in_array($requestStatus, self::RFQ_SUPPLIER_ADD_STATUSES, true);

        if (! $canEditHeader && ! $canFullSync && ! $canAddSuppliers) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_update_status')]]);
        }

        if ($hasQuotationsPayload && ! $canFullSync && ! $canAddSuppliers) {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_quotations_sync_status')],
            ]);
        }

        $actorUserId = (int) $this->authUser()->id;
        $supplierAddMail = null;
        $deadlineExtendedRequestId = null;

        $result = DB::connection('procurement')->transaction(function () use (
            $payload,
            $request,
            $id,
            $hasQuotationsPayload,
            $canEditHeader,
            $canFullSync,
            $canAddSuppliers,
            $actorUserId,
            &$supplierAddMail,
            &$deadlineExtendedRequestId,
        ): array {
            if ($canEditHeader) {
                $deadlineExtendedRequestId = $this->updateRequestHeader($request, $payload, $actorUserId);
            }

            if ($hasQuotationsPayload) {
                if ($canFullSync) {
                    $this->updateRequestQuotations($request, $payload['quotations']);
                } elseif ($canAddSuppliers) {
                    $supplierAddMail = $this->addSuppliersToRequest($request, $payload['quotations']);
                }
            }

            return $this->quotationRequestRepository->findAsArray($id)
                ?? throw new \RuntimeException("QuotationRequest #{$id} not found after update.");
        });

        if ($supplierAddMail !== null) {
            $this->notifyAfterSupplierAdd($supplierAddMail, $actorUserId);
        }

        if ($deadlineExtendedRequestId !== null) {
            $this->notifySuppliersOnDeadlineExtended($deadlineExtendedRequestId, $actorUserId);
        }

        return $result;
    }

    public function deleteOneItem(int $itemId): int
    {
        return $this->deleteItemsByIds([$itemId]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return int Number of items added
     */
    public function addItemsToRequest(int $requestId, array $items): int
    {
        $request = $this->quotationRequestRepository->findById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        if ((string) $request->status !== QuotationStatus::SLUG_DRAFT) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_add_items_status')]]);
        }

        if ($items === []) {
            throw ValidationException::withMessages(['items' => [__('api.quotation_request.val_add_items_empty')]]);
        }

        $this->assertValidRequestItems($items);

        $now = now();
        $rows = array_map(fn (array $item) => [
            'quotation_request_id' => $requestId,
            'arr_row_id_pr' => json_encode($this->normalizeRowIds($item['arr_row_id_pr'] ?? []), JSON_UNESCAPED_UNICODE),
            'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT),
            'created_at' => $now,
        ], $items);

        DB::connection('procurement')->transaction(function () use ($rows): void {
            $this->quotationRequestRepository->insertRequestItemsMany($rows);
        });
        $this->markPrRowsQuoted([['items' => $items]]);

        return count($rows);
    }

    /**
     * @param  list<int>  $itemIds
     */
    public function deleteItemsByIds(array $itemIds): int
    {
        $itemIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int) $id, $itemIds), static fn ($id) => $id > 0)));
        if ($itemIds === []) {
            throw ValidationException::withMessages(['item_ids' => [__('api.quotation_request.val_item_missing')]]);
        }

        $prRowIds = $this->prRowIdsOfRequestItems($itemIds);
        $deleted = DB::connection('procurement')->transaction(function () use ($itemIds): int {
            $deleted = 0;
            foreach ($itemIds as $itemId) {
                $deleted += $this->deleteRequestItemCore($itemId);
            }

            $this->quotationRepository->deleteOrphaned();

            return $deleted;
        });
        $this->resyncPrRows($prRowIds);

        return $deleted;
    }

    private function deleteRequestItemCore(int $itemId): int
    {
            $item = $this->quotationRequestRepository->findRequestItemById($itemId);
            if ($item === null) {
                throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_item_missing')]]);
            }

            $request = $this->quotationRequestRepository->findById((int) $item->quotation_request_id);
            if ($request === null) {
                throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_id_missing')]]);
            }

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

            if ((string) $request->status !== 'draft') {
                throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_delete_status')]]);
            }

        $quotationIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_request_item_id', $itemId)
            ->distinct()
            ->pluck('quotation_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($quotationIds as $quotationId) {
            $this->removeQuotationItemsWithBravoSync($quotationId, [$itemId]);
        }

        return $this->quotationRequestRepository->deleteRequestItemById($itemId);
    }

    public function cancelById(int $id, string $cancelReason = ''): int
    {
        $cancelReason = trim($cancelReason);
        if ($cancelReason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => [__('validation.fields.quotation_request.cancel_reason_required')],
            ]);
        }

        $updated = DB::connection('procurement')->transaction(function () use ($id, $cancelReason): int {
            $request = $this->quotationRequestRepository->findById($id);
            if ($request === null) {
                throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
            }

            $this->accessService->assertCanAccessRfq($this->authUser(), $request);

            if ((string) $request->status !== QuotationStatus::SLUG_DRAFT) {
                QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);
            }

            if (! in_array((string) $request->status, self::RFQ_CANCELLABLE_STATUSES, true)) {
                throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_update_status')]]);
            }

            $this->assertRfqCancelAllowedAgainstReviews($id);

            $now = now();
            $updated = $this->quotationRequestRepository->bulkUpdateStatus([$id], QuotationStatus::SLUG_CANCELLED);
            $this->quotationRequestRepository->updateById($id, [
                'cancel_reason' => $cancelReason,
            ]);
            $this->quotationRequestRepository->bulkCancelItemsByRequestIds([$id]);
            $this->quotationRepository->bulkCancelByRequestIds([$id]);
            $this->cancelDraftLikeReviewsForRequest($id, $cancelReason);

            return $updated;
        });
        $this->resyncPrRows($this->prRowIdsOfRequestItems(requestId: $id));

        return $updated;
    }

    /**
     * Block cancel RFQ nếu Review đã submitted (pending_approval) hoặc approved.
     */
    private function assertRfqCancelAllowedAgainstReviews(int $requestId): void
    {
        $blocking = DB::connection('procurement')->table('quotation_reviews')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_PENDING_APPROVAL,
                QuotationStatus::SLUG_APPROVED,
            ]))
            ->exists();

        if ($blocking) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_cancel_blocked_by_review')],
            ]);
        }
    }

    /**
     * Khi hủy RFQ và review còn draft/evaluating/pending_evaluation/rejected → cancel review kèm theo.
     * (pending_approval / approved vẫn bị chặn bởi assertRfqCancelAllowedAgainstReviews.)
     */
    private function cancelDraftLikeReviewsForRequest(int $requestId, string $cancelReason): void
    {
        $reason = trim($cancelReason) !== ''
            ? $cancelReason
            : (string) __('api.quotation_request.auto_cancel_review_with_rfq_reason');

        DB::connection('procurement')->table('quotation_reviews')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_DRAFT,
                QuotationStatus::SLUG_EVALUATING,
                QuotationStatus::SLUG_PENDING_EVALUATION,
                QuotationStatus::SLUG_REJECTED,
            ]))
            ->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                'cancel_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * Force-complete escape: cancel mọi Review active (kể cả pending_approval) để tránh RFQ completed
     * trong khi Review vẫn chờ duyệt. Không đụng approved.
     */
    private function cancelActiveReviewsForRequest(int $requestId, string $cancelReason): void
    {
        $reason = trim($cancelReason) !== ''
            ? mb_substr($cancelReason, 0, 500)
            : (string) __('api.quotation_request.auto_cancel_review_on_force_complete_reason');

        DB::connection('procurement')->table('quotation_reviews')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', QuotationStatus::idsOf(QuotationReviewRepository::ACTIVE_REVIEW_STATUS_SLUGS))
            ->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                'cancel_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * Return / cancel quotation(item) khi còn Review active → chặn để tránh candidates/selections stale.
     */
    public function assertNoActiveReviewBlockingBuyerMutation(int $requestId): void
    {
        if ($this->requestHasActiveReview($requestId)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_mutation_blocked_by_active_review')],
            ]);
        }
    }

    public function requestHasActiveReview(int $requestId): bool
    {
        return DB::connection('procurement')->table('quotation_reviews')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', QuotationStatus::idsOf(QuotationReviewRepository::ACTIVE_REVIEW_STATUS_SLUGS))
            ->exists();
    }

    public function sendById(int $id, int $sentByUserId = 0): int
    {
        if ($id <= 0) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_id_missing')]]);
        }

        $request = $this->quotationRequestRepository->findById($id);
        abort_if($request === null, 404, __('api.quotation_request.not_found'));

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        if (! in_array((string) $request->status, self::SENDABLE_STATUSES, true)) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_send_status')]]);
        }

        if ($this->quotationRepository->getRequestIdsWithoutQuotations([$id]) !== []) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_send_no_suppliers')]]);
        }

        if ($this->quotationRepository->countDraftQuotationsForRequest($id) === 0) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_send_no_suppliers')]]);
        }

        // Partial send allowed: unassigned lines stay on the RFQ and can be assigned + sent later
        // (addSuppliersToRequest works while pending_response / pending_evaluation).

        $today = Carbon::today()->toDateString();
        $expiredDate = trim((string) ($request->expired_date ?? ''));
        if ($expiredDate === '') {
            $expiredDate = Carbon::today()->addDays(10)->toDateString();
        } else {
            $expiredDate = QuoteManagementRule::normalizeDateString($expiredDate);
        }

        QuoteManagementRule::assertExpiredNotBeforeToday($expiredDate);
        QuoteManagementRule::assertExpiredNotBeforeRequestDate($expiredDate, $today);
        $this->assertEstimatedQuotationDatesWithinSendWindow($id, $today, $expiredDate);

        $updated = DB::connection('procurement')->transaction(function () use ($id, $today, $expiredDate): int {
            $updated = $this->quotationRequestRepository->bulkSendRequests([$id], $today, $expiredDate);
            $this->quotationRequestRepository->bulkUpdateAssignedItemStatusByRequestIds(
                [$id],
                QuotationStatus::SLUG_PENDING_RESPONSE
            );
            $this->quotationRepository->bulkSendQuotationsByRequestIds(
                [$id],
                QuotationStatus::SLUG_DRAFT,
                QuotationStatus::SLUG_PENDING_RESPONSE,
                $today
            );
            $this->quotationRepository->bulkUpdateItemStatusByRequestIds(
                [$id],
                QuotationStatus::SLUG_DRAFT,
                QuotationStatus::SLUG_PENDING_RESPONSE
            );
            $this->quotationRepository->bulkUpdateExpiredDateByRequestIds([$id], $expiredDate);

            return $updated;
        });

        if ($updated > 0) {
            $this->notifySupplierApproversOnSend($id, $sentByUserId);
        }

        return $updated;
    }

    /**
     * Ngày cần báo giá trên dòng QR phải <= quotations.expired_date (fallback RFQ expired)
     * và >= request_date gửi. null EstimatedQuotationDate được bỏ qua.
     */
    private function assertEstimatedQuotationDatesWithinSendWindow(
        int $requestId,
        string $minDate,
        string $maxDate,
    ): void {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $draftId = QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT);

        $draftQuotations = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->where('status_id', $draftId)
            ->get(['id', 'expired_date']);

        if ($draftQuotations->isEmpty()) {
            return;
        }

        $invalidCount = 0;
        $minDay = Carbon::parse($minDate)->startOfDay();
        $rfqMaxDay = Carbon::parse($maxDate)->startOfDay();

        foreach ($draftQuotations as $quotation) {
            $maxDay = $rfqMaxDay;
            $quotationMax = trim((string) ($quotation->expired_date ?? ''));
            if ($quotationMax !== '') {
                try {
                    $qDay = Carbon::parse(QuoteManagementRule::normalizeDateString($quotationMax))->startOfDay();
                    if ($qDay->lt($maxDay)) {
                        $maxDay = $qDay;
                    }
                } catch (\Throwable) {
                    // keep RFQ max
                }
            }

            $rowIdsQr = DB::connection('procurement')->table('quotation_items')
                ->where('quotation_id', (int) $quotation->id)
                ->where('status_id', '!=', $cancelledId)
                ->pluck('row_id_qr')
                ->map(static fn ($raw) => QuotationRepository::normalizeRowIdQr($raw))
                ->filter(static fn (string $id) => $id !== '')
                ->unique()
                ->values()
                ->all();

            $estimatedDates = [];
            if ($rowIdsQr !== []) {
                foreach ($this->fetchQrBizDocDetailRows($rowIdsQr) as $detail) {
                    $estimatedDates[] = $detail['estimated_quotation_date'] ?? null;
                }
            }

            foreach ($estimatedDates as $raw) {
                if ($raw instanceof \DateTimeInterface) {
                    $raw = $raw->format('Y-m-d');
                } else {
                    $raw = trim((string) ($raw ?? ''));
                }

                if ($raw === '') {
                    continue;
                }

                try {
                    $date = QuoteManagementRule::normalizeDateString($raw);
                } catch (\Throwable) {
                    $invalidCount++;

                    continue;
                }

                $day = Carbon::parse($date)->startOfDay();
                if ($day->lt($minDay) || $day->gt($maxDay)) {
                    $invalidCount++;
                }
            }
        }

        if ($invalidCount > 0) {
            throw ValidationException::withMessages([
                'estimated_quotation_date' => [__('api.quotation_request.val_send_estimated_date_out_of_range', [
                    'count' => $invalidCount,
                    'min' => Carbon::parse($minDate)->format('d/m/Y'),
                    'max' => Carbon::parse($maxDate)->format('d/m/Y'),
                ])],
            ]);
        }
    }

    private function notifySupplierApproversOnSend(
        int $requestId,
        int $sentByUserId,
        ?array $onlyCompanyCodes = null,
    ): void {
        $request = $this->quotationRequestRepository->findById($requestId);
        if ($request === null) {
            return;
        }

        $requestCode = trim((string) ($request->code ?? ''));
        $quotationsBySupplier = $this->quotationRepository->mapQuotationsBySupplierForRequest($requestId);
        $customerIds = array_values(array_filter(
            array_map('intval', array_keys($quotationsBySupplier)),
            static fn (int $id) => $id > 0
        ));

        if ($onlyCompanyCodes !== null) {
            $companyCodeByCustomerId = $this->mapCustomerCompanyCodesForRequest($requestId);
            $filter = array_flip(array_map('strval', $onlyCompanyCodes));
            $customerIds = array_values(array_filter(
                $customerIds,
                static fn (int $customerId) => isset($filter[$companyCodeByCustomerId[(string) $customerId] ?? ''])
            ));
        }

        if ($customerIds === []) {
            return;
        }

        $recipients = $this->querySupplierUserRecipients($customerIds);
        if ($recipients->isEmpty()) {
            return;
        }

        $sentByUsername = $sentByUserId > 0
            ? $this->quoteUsername($sentByUserId)
            : '—';

        $listUrl = $this->quoteFrontendUrl('supplier_quotations');
        $notifiedEmails = [];

        foreach ($recipients as $recipient) {
            $email = trim((string) $recipient->email);
            if ($email === '' || isset($notifiedEmails[$email])) {
                continue;
            }

            $customerId = (int) ($recipient->customer_id ?? 0);
            $quotation = $quotationsBySupplier[(string) $customerId] ?? null;
            if ($quotation === null) {
                continue;
            }

            $quotationCode = trim((string) ($quotation['code'] ?? ''));
            if ($quotationCode === '') {
                continue;
            }

            $this->sendQuoteMail(
                $email,
                new QuotationSentToSupplierNotification(
                    $requestCode !== '' ? $requestCode : '—',
                    $quotationCode,
                    $this->quoteMailLocale($recipient->language ?? null),
                    $listUrl,
                    $sentByUsername,
                    quotationId: $quotation['id'],
                    customerId: $customerId,
                ),
                'quotation_sent_supplier_mail_failed',
                [
                    'request_id' => $requestId,
                    'user_id' => (int) $recipient->id,
                    'customer_id' => $customerId,
                ],
            );
            $notifiedEmails[$email] = true;
        }
    }

    /**
     * @return array<string, string> customer_id => company_code
     */
    private function mapCustomerCompanyCodesForRequest(int $requestId): array
    {
        $rows = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->select(['biz_doc_id_qr'])
            ->get();

        $bizMap = $this->quotationRepository->mapBizDocFields(
            $rows->pluck('biz_doc_id_qr')->map(static fn ($v) => (string) $v)->all()
        );

        $map = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            $customerId = (int) ($bizMap[$bizDocId]['customer_id'] ?? 0);
            $companyCode = trim((string) ($bizMap[$bizDocId]['company_code'] ?? ''));
            if ($customerId > 0 && $companyCode !== '' && ! isset($map[(string) $customerId])) {
                $map[(string) $customerId] = $companyCode;
            }
        }

        return $map;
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

    private function querySupplierManagerRecipients(array $customerIds): Collection
    {
        return $this->querySupplierUserRecipients($customerIds);
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    /**
     * @return array{items: list<array<string, mixed>>, total: int, meta?: array<string, mixed>}
     */
    public function cancelRequestItemById(int $itemId, string $cancelReason): void
    {
        $this->cancelRequestItemsByIds([$itemId], $cancelReason);
    }

    /**
     * @param  list<int>  $itemIds
     */
    public function cancelRequestItemsByIds(array $itemIds, string $cancelReason): int
    {
        $itemIds = array_values(array_unique(array_filter(array_map(static fn ($id) => (int) $id, $itemIds), static fn ($id) => $id > 0)));
        if ($itemIds === []) {
            throw ValidationException::withMessages(['item_ids' => [__('api.quotation_request.val_item_missing')]]);
        }

        $cancelReason = trim($cancelReason);
        if ($cancelReason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => [__('validation.fields.quotation_request.cancel_reason_required')],
            ]);
        }

        $allQuotationIds = [];
        $requestIds = [];

        DB::connection('procurement')->transaction(function () use ($itemIds, $cancelReason, &$allQuotationIds, &$requestIds): void {
            foreach ($itemIds as $itemId) {
                $result = $this->cancelRequestItemCore($itemId, $cancelReason);
                $allQuotationIds = array_merge($allQuotationIds, $result['quotation_ids']);
                $requestIds[] = $result['request_id'];
            }

            foreach (array_values(array_unique($requestIds)) as $requestId) {
                $this->recalcRequestTree($requestId);
            }
        });

        $this->resyncPrRows($this->prRowIdsOfRequestItems($itemIds));
        $this->notifySuppliersOnLineCancelled(
            array_values(array_unique($allQuotationIds)),
            (int) $this->authUser()->id,
        );

        return count($itemIds);
    }

    /**
     * @return array{request_id: int, quotation_ids: list<int>}
     */
    private function cancelRequestItemCore(int $itemId, string $cancelReason): array
    {
        $line = $this->quotationRequestRepository->findRequestItemById($itemId);
        if ($line === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_item_missing')]]);
        }

        $request = $this->quotationRequestRepository->findById((int) $line->quotation_request_id);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);

        if (! in_array((string) $request->status, [
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ], true)) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_cancel_line_status')]]);
        }

        if (QuotationStatus::slugOf((int) $line->status_id) === QuotationStatus::SLUG_CANCELLED) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_line_already_cancelled')]]);
        }

        $requestId = (int) $request->id;

        // Inside outer TX from cancelRequestItemsByIds: lock RFQ then block if Review active.
        $this->lockRfqAndAssertNoActiveReview($requestId);

        $quotationIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_request_item_id', $itemId)
            ->distinct()
            ->pluck('quotation_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

            DB::connection('procurement')->table('quotation_request_items')->where('id', $itemId)->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                'cancel_reason' => $cancelReason,
                'updated_at' => now(),
            ]);

        $this->quotationRepository->cancelItemsByRequestItemId($itemId);

            foreach ($quotationIds as $quotationId) {
                $this->quotationRepository->cancelQuotationIfNoActiveItems($quotationId);
            }

        return [
            'request_id' => $requestId,
            'quotation_ids' => $quotationIds,
        ];
    }

    public function extendRequestDeadline(int $requestId, string $expiredDate): void
    {
        $request = $this->quotationRequestRepository->findById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);

        if (! in_array((string) $request->status, [
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ], true)) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_extend_status')]]);
        }

        $requestDate = (string) ($request->request_date ?? '');
        $expiredDate = trim($expiredDate);
        if ($expiredDate === '') {
            throw ValidationException::withMessages([
                'expired_date' => [__('validation.fields.quotation_request.expired_required')],
            ]);
        }
        $expiredDate = QuoteManagementRule::normalizeDateString($expiredDate);
        QuoteManagementRule::assertExpiredNotBeforeRequestDate($expiredDate, $requestDate);
        QuoteManagementRule::assertExpiredNotBeforeToday($expiredDate);

        $oldExpired = trim((string) ($request->expired_date ?? ''));

        DB::connection('procurement')->transaction(function () use ($requestId, $expiredDate, $oldExpired): void {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->lockForUpdate()->first();
            $this->quotationRequestRepository->updateById($requestId, [
                'expired_date' => $expiredDate,
            ]);
            // Không cascade lên hạn ngắn hơn — chỉ clamp quotation đang vượt quá hạn RFQ mới.
            $this->quotationRepository->bulkClampExpiredDateNotAfterByRequestIds([$requestId], $expiredDate);
            // Sau khi rút hạn quotation: kéo EstimatedQuotationDate không vượt expired của từng phiếu.
            if ($oldExpired === '' || $expiredDate < $oldExpired) {
                $this->quotationRepository->clampEstimatedQuotationDatesNotAfterByRequestIds(
                    [$requestId],
                    (int) ($this->authUser()->id ?? 0),
                    'clamp_after_rfq_deadline_reduce',
                );
            }
            app(QuoteDeadlineMailService::class)->logChange(
                'rfq',
                $requestId,
                $oldExpired !== '' ? $oldExpired : null,
                $expiredDate,
                (int) ($this->authUser()->id ?? 0),
                'expired_date',
                'extend_rfq',
            );
        });

        $this->notifySuppliersOnDeadlineExtended($requestId, (int) $this->authUser()->id);
    }

    /**
     * Manual complete. RFQ with valid responded lines must go through Quotation Review
     * unless an admin provides force_complete_reason (audited escape hatch).
     * RFQ with zero responded lines must be cancelled (no-response), not completed.
     */
    public function completeRequestById(int $requestId, ?string $forceCompleteReason = null): void
    {
        $request = $this->quotationRequestRepository->findById($requestId);
        if ($request === null) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.not_found')]]);
        }

        $this->accessService->assertCanAccessRfq($this->authUser(), $request);

        QuoteManagementRule::assertRfqNotExpiredForBuyerAction($request);

        if ((string) $request->status !== QuotationStatus::SLUG_PENDING_EVALUATION) {
            throw ValidationException::withMessages(['id' => [__('api.quotation_request.val_complete_status')]]);
        }

        $this->assertRequestReadyToComplete($requestId);

        if (! $this->requestHasValidRespondedItems($requestId)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_complete_no_quotes_use_cancel')],
            ]);
        }

        $cancelActiveReviewsReason = null;
        $forceCompleteAudit = null;

        if (! $this->requestHasApprovedReview($requestId)) {
            $reason = trim((string) ($forceCompleteReason ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'id' => [__('api.quotation_request.val_complete_requires_review')],
                ]);
            }

            $actor = $this->authUser();
            $this->accessService->assertCanForceCompleteRfq($actor);

            // Audit + cancel active reviews + RFQ complete must share one TX (no orphan audit).
            $forceCompleteAudit = [
                'actor_user_id' => (int) ($actor->id ?? 0),
                'reason' => mb_substr($reason, 0, 191),
            ];
            $cancelActiveReviewsReason = trim((string) __('api.quotation_request.auto_cancel_review_on_force_complete_reason'))
                .' '.mb_substr($reason, 0, 120);
        }

        $this->finalizeRequestCompletion($requestId, $cancelActiveReviewsReason, $forceCompleteAudit);
    }

    /**
     * @param  array{actor_user_id: int, reason: string}|null  $forceCompleteAudit
     */
    private function finalizeRequestCompletion(
        int $requestId,
        ?string $cancelActiveReviewsReason = null,
        ?array $forceCompleteAudit = null,
    ): void {
        DB::connection('procurement')->transaction(function () use ($requestId, $cancelActiveReviewsReason, $forceCompleteAudit): void {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->lockForUpdate()->first();

            $statusId = (int) (DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->value('status_id') ?? 0);
            $status = QuotationStatus::slugOf($statusId);
            if ($status === QuotationStatus::SLUG_COMPLETED) {
                return;
            }

            if ($cancelActiveReviewsReason !== null && trim($cancelActiveReviewsReason) !== '') {
                $this->cancelActiveReviewsForRequest($requestId, $cancelActiveReviewsReason);
            }

            $this->quotationRequestRepository->bulkUpdateStatus([$requestId], QuotationStatus::SLUG_COMPLETED);
            DB::connection('procurement')->table('quotation_request_items')
                ->where('quotation_request_id', $requestId)
                ->where('status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED))
                ->update([
                    'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_COMPLETED),
                    'updated_at' => now(),
                ]);

            $this->quotationRepository->completeByRequestId($requestId);

            if ($forceCompleteAudit !== null) {
                app(QuoteDeadlineMailService::class)->logChange(
                    'rfq',
                    $requestId,
                    QuotationStatus::SLUG_PENDING_EVALUATION,
                    QuotationStatus::SLUG_COMPLETED,
                    (int) ($forceCompleteAudit['actor_user_id'] ?? 0),
                    'force_complete',
                    (string) ($forceCompleteAudit['reason'] ?? ''),
                );
            }
        });
    }

    /**
     * Public wrapper — Quotation Review approve completes the RFQ.
     */
    public function finalizeRequestCompletionPublic(int $requestId): void
    {
        $this->finalizeRequestCompletion($requestId);
    }

    /**
     * Lock RFQ then re-check active Review (call inside an open DB transaction).
     */
    public function lockRfqAndAssertNoActiveReview(int $requestId): void
    {
        DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->lockForUpdate()->first();
        $this->assertNoActiveReviewBlockingBuyerMutation($requestId);
    }

    private function assertRequestReadyToComplete(int $requestId): void
    {
        if ($this->requestHasPendingChildrenForComplete($requestId)) {
            throw ValidationException::withMessages([
                'id' => [__('api.quotation_request.val_complete_pending_children')],
            ]);
        }
    }

    private function requestHasPendingChildrenForComplete(int $requestId): bool
    {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);

        $hasPendingRequestItems = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->where('status_id', '!=', $cancelledId)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_PENDING_RESPONSE,
                QuotationStatus::SLUG_RETURNED,
            ]))
            ->exists();

        if ($hasPendingRequestItems) {
            return true;
        }

        $blockingQuotationStatusIds = QuotationStatus::idsOf(
            QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE
        );

        $hasBlockingQuotations = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->whereNotIn('status_id', [$cancelledId])
            ->whereIn('status_id', $blockingQuotationStatusIds)
            ->exists();

        if ($hasBlockingQuotations) {
            return true;
        }

        $blockingItemStatusIds = QuotationStatus::idsOf(
            QuoteManagementRule::BLOCKING_ITEM_STATUSES_FOR_COMPLETE
        );

        return DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')
                    ->from('quotations')
                    ->where('quotation_request_id', $requestId);
            })
            ->whereNotIn('status_id', [$cancelledId])
            ->whereIn('status_id', $blockingItemStatusIds)
            ->exists();
    }

    /**
     * RFQ hết hạn + không còn phản hồi hợp lệ → cancelled (no-response), không completed.
     */
    private function maybeMarkNoResponseExpiredRequest(int $requestId): void
    {
        $request = DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->first();
        if ($request === null) {
            return;
        }

        $rfqExpired = trim((string) ($request->expired_date ?? ''));
        if ($rfqExpired === '' || ! QuoteManagementRule::isResponseDeadlinePassed($rfqExpired)) {
            return;
        }

        $status = QuotationStatus::slugOf((int) $request->status_id);
        if (in_array($status, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
            QuotationStatus::SLUG_DRAFT,
        ], true)) {
            return;
        }

        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        // Báo giá hợp lệ = có ít nhất 1 dòng responded (no_quote không đủ để complete / tạo review).
        $hasValidQuote = DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')->from('quotations')->where('quotation_request_id', $requestId);
            })
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_RESPONDED,
                QuotationStatus::SLUG_PENDING_EVALUATION,
                QuotationStatus::SLUG_COMPLETED,
            ]))
            ->exists();

        if ($hasValidQuote) {
            return;
        }

        // Không còn dòng answered hợp lệ → hủy RFQ (no-response), kể cả khi chỉ còn no_quote.
        $pendingLeft = DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')->from('quotations')->where('quotation_request_id', $requestId);
            })
            ->whereIn('status_id', QuotationStatus::idsOf(
                QuoteManagementRule::PENDING_ITEM_STATUSES_FOR_EXPIRY_CANCEL
            ))
            ->exists();

        if ($pendingLeft) {
            return;
        }

        DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->update([
            'status_id' => $cancelledId,
            'cancel_reason' => (string) __('api.quotation_request.auto_expired_no_response_reason'),
            'updated_at' => now(),
        ]);
    }

    /**
     * Trả lại NCC theo từng báo giá — không bắt buộc toàn bộ YCBG pending_evaluation.
     */
    private function isActiveSupplierUserOfCustomer(int $userId, int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        return $this->userRepository->isActiveSupplierUserOfCustomer($userId, $customerId);
    }

    private function notifyInternalPicAssigned(
        int $assigneeUserId,
        array $requestCodes,
        int $assignedByUserId,
        int $createdByUserId = 0,
        ?\App\Support\PrDocumentType $sourceType = null,
    ): void {
        if ($assigneeUserId <= 0 || $requestCodes === []) {
            return;
        }

        $email = $this->mailService->resolveRecipientByUserId($assigneeUserId);
        if ($email === null) {
            return;
        }

        $resolvedType = $sourceType
            ?? $this->resolvePrDocumentTypeFromRequestCodes($requestCodes);

        $this->sendQuoteMail(
            $email,
            new QuotationAssignedNotification(
                $requestCodes,
                $this->quoteMailLocaleForUser($assigneeUserId),
                $this->quoteFrontendUrl('pmsx_quotation_requests'),
                $this->quoteUsername($assignedByUserId),
                $resolvedType,
            ),
            'quotation_assigned_mail_failed',
            ['assignee_user_id' => $assigneeUserId, 'codes' => $requestCodes],
            $this->mailService->resolveCcExcludingToUser($createdByUserId, $assigneeUserId),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $created
     */
    private function resolvePrDocumentTypeFromCreatedRequests(array $created): \App\Support\PrDocumentType
    {
        $codes = [];
        foreach ($created as $request) {
            $code = trim((string) ($request['code'] ?? ''));
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        return $this->resolvePrDocumentTypeFromRequestCodes($codes);
    }

    /**
     * @param  list<string>  $requestCodes
     */
    private function resolvePrDocumentTypeFromRequestCodes(array $requestCodes): \App\Support\PrDocumentType
    {
        $codes = array_values(array_filter(array_map(
            static fn ($c) => trim((string) $c),
            $requestCodes
        ), static fn (string $c): bool => $c !== ''));
        if ($codes === []) {
            return \App\Support\PrDocumentType::Inquiry;
        }

        $requestId = (int) DB::connection('procurement')->table('quotation_requests')->whereIn('code', $codes)->value('id');
        if ($requestId < 1) {
            return \App\Support\PrDocumentType::Inquiry;
        }

        $arr = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->orderBy('id')
            ->value('arr_row_id_pr');
        $rowIds = $this->normalizeRowIds($arr ?? []);
        $firstRowId = $rowIds[0] ?? null;
        if ($firstRowId === null) {
            return \App\Support\PrDocumentType::Inquiry;
        }

        $row = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId) = ?', [$firstRowId])
            ->selectRaw('CAST(B30BizDoc.PurHH AS INT) AS pur_hh, CAST(B30BizDoc.PurTT AS INT) AS pur_tt, CAST(B30BizDoc.PurNL AS INT) AS pur_nl')
            ->first();

        if ($row === null) {
            return \App\Support\PrDocumentType::Inquiry;
        }

        return \App\Support\PrDocumentType::tryFromFlags(
            (int) ($row->pur_hh ?? 0),
            (int) ($row->pur_tt ?? 0),
            (int) ($row->pur_nl ?? 0),
        ) ?? \App\Support\PrDocumentType::Inquiry;
    }

    /**
     * @param  array{request_id: int, new_company_codes: list<string>, extended_quotation_ids: list<int>}  $plan
     */
    private function notifyAfterSupplierAdd(array $plan, int $actorUserId): void
    {
        $requestId = (int) ($plan['request_id'] ?? 0);
        if ($requestId <= 0) {
            return;
        }

        $newCodes = $plan['new_company_codes'] ?? [];
        if ($newCodes !== []) {
            $this->notifySupplierApproversOnSend($requestId, $actorUserId, $newCodes);
        }

        foreach ($plan['extended_quotation_ids'] ?? [] as $quotationId) {
            $this->notifySupplierQuotationMilestone(
                (int) $quotationId,
                'quotation_supplier_new_lines',
                $actorUserId,
                'quotation_supplier_new_lines_mail_failed',
            );
        }
    }

    private function notifySuppliersOnLineCancelled(array $quotationIds, int $actorUserId): void
    {
        foreach (array_values(array_unique(array_filter($quotationIds, static fn ($id) => $id > 0))) as $quotationId) {
            $this->notifySupplierQuotationMilestone(
                $quotationId,
                'quotation_line_cancelled',
                $actorUserId,
                'quotation_line_cancelled_mail_failed',
            );
        }
    }

    private function notifySuppliersOnDeadlineExtended(int $requestId, int $actorUserId): void
    {
        $request = $this->quotationRequestRepository->findById($requestId);
        if ($request === null || (string) $request->status === QuotationStatus::SLUG_DRAFT) {
            return;
        }

        $expiredDate = trim((string) ($request->expired_date ?? ''));
        $statusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);

        $quotationIds = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', $statusIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($quotationIds as $quotationId) {
            $this->notifySupplierQuotationMilestone(
                $quotationId,
                'quotation_deadline_extended',
                $actorUserId,
                'quotation_deadline_extended_mail_failed',
                $expiredDate !== '' ? $expiredDate : null,
            );
        }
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

        $bizDocId = trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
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
     * Gửi mail tới toàn bộ user NCC active có email.
     *
     * @return list<int>
     */
    private function resolveSupplierQuotationRecipientUserIds(
        int $quotationId,
        int $customerId,
        bool $includeManagers,
    ): array {
        unset($quotationId, $includeManagers);

        $userIds = [];
        foreach ($this->querySupplierUserRecipients([$customerId]) as $user) {
            $userIds[] = (int) $user->id;
        }

        return array_values(array_unique(array_filter($userIds, static fn ($id) => $id > 0)));
    }

    private function persistOne(array $payload): object
    {
        $id = DB::connection('procurement')->table('quotation_requests')->insertGetId([
            'code' => $payload['code'],
            'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT),
            'created_by_user_id' => $payload['created_by_user_id'],
            'person_in_charge_user_id' => $payload['person_in_charge_user_id'],
            'created_at' => now(),
        ]);

        $quotationRequest = $this->quotationRequestRepository->findById($id)
            ?? throw new \RuntimeException("QuotationRequest #{$id} not found after insert.");

        $now = now();
        $items = array_map(fn (array $item) => [
            'quotation_request_id' => (int) $quotationRequest->id,
            'arr_row_id_pr' => json_encode($this->normalizeRowIds($item['arr_row_id_pr'] ?? []), JSON_UNESCAPED_UNICODE),
            'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT),
            'created_at' => $now,
        ], $payload['items']);

        $this->quotationRequestRepository->insertRequestItemsMany($items);

        return $quotationRequest;
    }

    private function quotationRequestCodePrefix(?Carbon $date = null): string
    {
        $date ??= now();

        return self::RFQ_CODE_PREFIX
            .$date->format('m')
            .'/'
            .$date->format('y')
            .'-';
    }

    private function peekNextQuotationRequestSequence(string $rfqPrefix): int
    {
        $maxRfqCode = DB::connection('procurement')->table('quotation_requests')
            ->where('code', 'like', $rfqPrefix.'%')
            ->max('code');

        $nextSequence = 1;
        if (is_string($maxRfqCode) && str_starts_with($maxRfqCode, $rfqPrefix)) {
            $suffix = substr($maxRfqCode, strlen($rfqPrefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $nextSequence = (int) $suffix + 1;
            }
        }

        return $nextSequence;
    }

    private function formatQuotationRequestCode(string $prefix, int $sequence): string
    {
        return $prefix.($sequence >= 1000
            ? (string) $sequence
            : str_pad((string) $sequence, 3, '0', STR_PAD_LEFT));
    }

    /**
     * @return int|null request id when deadline was extended on a sent RFQ (triggers supplier mail after commit)
     */
    private function updateRequestHeader(object $request, array $payload, int $actorUserId): ?int
    {
        $updates = [];
        $deadlineExtendedRequestId = null;
        $notifyPicAssignee = null;

        if (
            array_key_exists('expired_date', $payload)
            && in_array((string) $request->status, [
                QuotationStatus::SLUG_PENDING_RESPONSE,
                QuotationStatus::SLUG_PENDING_EVALUATION,
            ], true)
        ) {
            $nextExpiredRaw = trim((string) $payload['expired_date']);
            if ($nextExpiredRaw === '') {
                throw ValidationException::withMessages([
                    'expired_date' => [__('validation.fields.quotation_request.expired_required')],
                ]);
            }
            $nextExpiredStr = QuoteManagementRule::normalizeDateString($nextExpiredRaw);
            $requestDate = trim((string) ($request->request_date ?? ''));
            QuoteManagementRule::assertExpiredNotBeforeRequestDate($nextExpiredStr, $requestDate);
            $currentExpired = trim((string) ($request->expired_date ?? ''));
            if ($currentExpired !== $nextExpiredStr) {
                $updates['expired_date'] = $nextExpiredStr;
                $deadlineExtendedRequestId = (int) $request->id;
            }
        }

        if (
            array_key_exists('person_in_charge_user_id', $payload)
            && (string) $request->status === QuotationStatus::SLUG_DRAFT
        ) {
            $newPic = (int) $payload['person_in_charge_user_id'];
            $currentPic = (int) ($request->person_in_charge_user_id ?? 0);
            if ($newPic > 0 && $newPic !== $currentPic) {
                $updates['person_in_charge_user_id'] = $newPic;
                if ($newPic !== $actorUserId) {
                    $code = trim((string) ($request->code ?? ''));
                    if ($code !== '') {
                        $notifyPicAssignee = ['user_id' => $newPic, 'codes' => [$code]];
                    }
                }
            }
        }

        if ($updates !== []) {
            $requestId = (int) $request->id;
            $this->quotationRequestRepository->updateById($requestId, $updates);

            if (isset($updates['expired_date'])) {
                $this->quotationRepository->bulkUpdateExpiredDateByRequestIds([$requestId], (string) $updates['expired_date']);
                $this->quotationRepository->unlockQuotationsByRequestIds([$requestId]);
            }
        }

        if ($notifyPicAssignee !== null) {
            $this->notifyInternalPicAssigned(
                (int) $notifyPicAssignee['user_id'],
                $notifyPicAssignee['codes'],
                $actorUserId,
                (int) ($request->created_by_user_id ?? 0),
            );
        }

        return $deadlineExtendedRequestId;
    }

    /**
     * Đồng bộ gán NCC theo diff: giữ nguyên báo giá đã có, chỉ thêm/xóa khi assignment đổi.
     *
     * @param  array<int, array{
     *   code: string, company_code: string,
     *   items: array<int, array{quotation_request_item_id: int}>
     * }>  $quotationPayloads
     */
    private function quotationStatusForRequest(object $request): string
    {
        return (string) $request->status === QuotationStatus::SLUG_DRAFT
            ? QuotationStatus::SLUG_DRAFT
            : QuotationStatus::SLUG_PENDING_RESPONSE;
    }

    /**
     * @param  array{quote_date: ?string, expired_date: ?string}  $dates
     * @return array<string, mixed>
     */
    private function buildQuotationInsertRow(
        int $requestId,
        int $customerId,
        string $quotationStatus,
        array $dates,
        mixed $now,
    ): array {
        $customer = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.Id', $customerId)
            ->where('B20Customer.IsGroup', 0)
            ->first([
                'B20Customer.Code AS code',
                'B20Customer.Address AS address',
            ]);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_supplier_not_found')],
            ]);
        }

        $address = trim((string) ($customer->address ?? ''));

        $docDate = Carbon::parse($now);
        $docNoPrefix = self::BRAVO_QUOTATION_REQUEST_DOC_CODE
            .$docDate->format('m')
            .'/'
            .$docDate->format('y')
            .'-';
        $maxDocNo = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->where('DocNo', 'like', $docNoPrefix.'%')
            ->max('DocNo');
        $nextSequence = 1;
        if (is_string($maxDocNo) && str_starts_with($maxDocNo, $docNoPrefix)) {
            $suffix = substr($maxDocNo, strlen($docNoPrefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $nextSequence = (int) $suffix + 1;
            }
        }
        $docNo = $docNoPrefix.($nextSequence >= 1000
            ? (string) $nextSequence
            : str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT));

        $employeeId = 0;
        $deptId = 0;
        $user = auth()->user();
        if ($user instanceof User) {
            $employeeId = (int) ($this->userRepository->bravoResolveEmployeeId((string) $user->username) ?? 0);
            $deptId = (int) ($this->userRepository->bravoResolveDeptId((string) $user->username) ?? 0);
        }

        $statusId = QuotationStatus::idOf($quotationStatus);
        $docStatus = QuotationStatus::bravoDocStatusForId($statusId);

        DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')->insert([
            'CustomerId' => $customerId,
            'Address' => $address,
            'BranchCode' => self::BRAVO_DEFAULT_BRANCH_CODE,
            'DocCode' => self::BRAVO_QUOTATION_REQUEST_DOC_CODE,
            'DocNo' => $docNo,
            'DocDate' => $dates['quote_date'] ?? $now,
            'CurrencyCode' => self::BRAVO_DEFAULT_CURRENCY_CODE,
            'ExchangeRate' => self::BRAVO_DEFAULT_EXCHANGE_RATE,
            'EmployeeId' => $employeeId > 0 ? $employeeId : null,
            'DeptId' => $deptId > 0 ? $deptId : null,
            'DocStatus' => $docStatus ?? 0,
        ]);

        $bizDocId = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocNo', $docNo)
            ->where('DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->value(DB::raw('CAST(BizDocId AS NVARCHAR(64))'));

        if ($bizDocId === null || trim((string) $bizDocId) === '') {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_supplier_not_found')],
            ]);
        }

        $bizDocId = trim((string) $bizDocId);

        return [
            'quotation_request_id' => $requestId,
            'status' => $quotationStatus,
            'biz_doc_id_qr' => $bizDocId,
            'expired_date' => $dates['expired_date'],
            'created_at' => $now,
        ];
    }

    /**
     * Header B30BizDoc "lựa chọn nhà cung cấp" (QC) — tạo khi buyer gửi duyệt phiếu đánh giá báo giá
     * (`submit()`). CHỈ tạo header — B30BizDocDetail insert riêng ở `insertBravoSupplierSelectionDocDetails()`;
     * tổng tiền (6 field VND) cộng ngay sau khi insert/replace details, ở `updateSupplierSelectionDocTotals()`.
     *
     * DocStatus: 1 = gửi duyệt / chờ L1, 2 = duyệt L1 / chờ L2, 4 = duyệt L2 (hoàn thiện).
     *
     * @return array{biz_doc_id: string, employee_id2: ?int}
     */
    public function insertBravoSupplierSelectionDoc(int $requestId, int $reviewedByUserId, string $description = ''): array
    {
        $now = now();
        $docDate = Carbon::parse($now);
        $docNoPrefix = self::BRAVO_SUPPLIER_SELECTION_DOC_CODE
            .$docDate->format('y')
            .'/'
            .$docDate->format('m')
            .'-';
        $maxDocNo = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->where('DocNo', 'like', $docNoPrefix.'%')
            ->max('DocNo');
        $nextSequence = 1;
        if (is_string($maxDocNo) && str_starts_with($maxDocNo, $docNoPrefix)) {
            $suffix = substr($maxDocNo, strlen($docNoPrefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $nextSequence = (int) $suffix + 1;
            }
        }
        $docNo = $docNoPrefix.($nextSequence >= 1000
            ? (string) $nextSequence
            : str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT));

        $reviewer = $this->userRepository->findById($reviewedByUserId);
        $employeeId = 0;
        $deptId = 0;
        if ($reviewer !== null) {
            $employeeId = (int) ($this->userRepository->bravoResolveEmployeeId((string) $reviewer->username) ?? 0);
            $deptId = (int) ($this->userRepository->bravoResolveDeptId((string) $reviewer->username) ?? 0);
        }

        $employeeId2 = $this->resolvePrEmployeeIdForRequest($requestId);

        DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')->insert([
            'BranchCode' => self::BRAVO_DEFAULT_BRANCH_CODE,
            'DocCode' => self::BRAVO_SUPPLIER_SELECTION_DOC_CODE,
            'DocNo' => $docNo,
            'DocDate' => $now,
            'CurrencyCode' => self::BRAVO_DEFAULT_CURRENCY_CODE,
            'ExchangeRate' => self::BRAVO_DEFAULT_EXCHANGE_RATE,
            'ParentBizDocId' => '',
            'Description' => trim($description),
            'EmployeeId2' => $employeeId2,
            'EmployeeId' => $employeeId > 0 ? $employeeId : null,
            'DeptId' => $deptId > 0 ? $deptId : null,
            'DocStatus' => 1,
        ]);

        $bizDocId = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocNo', $docNo)
            ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->value(DB::raw('CAST(BizDocId AS NVARCHAR(64))'));

        if ($bizDocId === null || trim((string) $bizDocId) === '') {
            throw new \RuntimeException('Không tạo được BizDocId cho phiếu lựa chọn nhà cung cấp (QC).');
        }

        return [
            'biz_doc_id' => trim((string) $bizDocId),
            'employee_id2' => $employeeId2,
        ];
    }

    /**
     * Resubmit after reject: reuse existing QC header (reset DocStatus=1, refresh description/Employee*).
     *
     * @return array{biz_doc_id: string, employee_id2: ?int}
     */
    public function updateBravoSupplierSelectionDoc(
        string $qcBizDocId,
        int $requestId,
        int $reviewedByUserId,
        string $description = '',
    ): array {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            throw new \InvalidArgumentException('QC BizDocId is required.');
        }

        $reviewer = $this->userRepository->findById($reviewedByUserId);
        $employeeId = 0;
        $deptId = 0;
        if ($reviewer !== null) {
            $employeeId = (int) ($this->userRepository->bravoResolveEmployeeId((string) $reviewer->username) ?? 0);
            $deptId = (int) ($this->userRepository->bravoResolveDeptId((string) $reviewer->username) ?? 0);
        }

        $employeeId2 = $this->resolvePrEmployeeIdForRequest($requestId);

        $updated = DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->update([
                'Description' => trim($description),
                'EmployeeId2' => $employeeId2,
                'EmployeeId' => $employeeId > 0 ? $employeeId : null,
                'DeptId' => $deptId > 0 ? $deptId : null,
                'DocStatus' => 1,
            ]);

        if ($updated < 1) {
            throw new \RuntimeException('Không cập nhật được phiếu QC trên Bravo.');
        }

        return [
            'biz_doc_id' => $qcBizDocId,
            'employee_id2' => $employeeId2,
        ];
    }

    public function replaceBravoSupplierSelectionDocDetails(
        string $qcBizDocId,
        int $reviewId,
        array $remarksByReviewItemId = [],
    ): void {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return;
        }

        DB::connection(self::BRAVO_CONNECTION)->statement(
            'DELETE FROM B30BizDocDetail WHERE CONVERT(VARCHAR(64), BizDocId) = ?',
            [$qcBizDocId]
        );

        $this->insertBravoSupplierSelectionDocDetails($qcBizDocId, $reviewId, $remarksByReviewItemId);
    }

    public function setSupplierSelectionDocStatus(string $qcBizDocId, int $docStatus): void
    {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return;
        }

        DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->update(['DocStatus' => $docStatus]);
    }

    /**
     * Expected-state CAS transition for QC DocStatus. Returns false if stale.
     */
    public function transitionSupplierSelectionDocStatus(string $qcBizDocId, int $fromStatus, int $toStatus): bool
    {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return false;
        }

        $affected = DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->where('DocStatus', $fromStatus)
            ->update(['DocStatus' => $toStatus]);

        return $affected > 0;
    }

    /**
     * Fail-closed Bravo read for QC authorization.
     *
     * @return array{
     *   ok: bool,
     *   exists: bool,
     *   doc_status: ?int,
     *   employee_id2: ?int,
     *   doc_no: ?string,
     *   error: ?string
     * }
     */
    public function readSupplierSelectionDocContext(string $qcBizDocId): array
    {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return [
                'ok' => true,
                'exists' => false,
                'doc_status' => null,
                'employee_id2' => null,
                'doc_no' => null,
                'error' => null,
            ];
        }

        try {
            $row = DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
                ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
                ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
                ->select(['DocStatus', 'EmployeeId2', 'DocNo'])
                ->first();

            if ($row === null) {
                return [
                    'ok' => true,
                    'exists' => false,
                    'doc_status' => null,
                    'employee_id2' => null,
                    'doc_no' => null,
                    'error' => null,
                ];
            }

            $employeeId2 = (int) ($row->EmployeeId2 ?? 0);
            $docNo = trim((string) ($row->DocNo ?? ''));

            return [
                'ok' => true,
                'exists' => true,
                'doc_status' => $row->DocStatus === null ? null : (int) $row->DocStatus,
                'employee_id2' => $employeeId2 > 0 ? $employeeId2 : null,
                'doc_no' => $docNo !== '' ? $docNo : null,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'exists' => false,
                'doc_status' => null,
                'employee_id2' => null,
                'doc_no' => null,
                'error' => 'bravo_unavailable',
            ];
        }
    }

    public function readSupplierSelectionDocStatus(string $qcBizDocId): ?int
    {
        $ctx = $this->readSupplierSelectionDocContext($qcBizDocId);
        if (! $ctx['ok']) {
            throw new \RuntimeException('bravo_unavailable');
        }

        return $ctx['doc_status'];
    }

    public function readSupplierSelectionEmployeeId2(string $qcBizDocId): ?int
    {
        $ctx = $this->readSupplierSelectionDocContext($qcBizDocId);
        if (! $ctx['ok']) {
            throw new \RuntimeException('bravo_unavailable');
        }

        return $ctx['employee_id2'];
    }

    /**
     * Verify local snapshot (per-line monetary + VND) matches Bravo QC before L2 approve.
     * Uses canonical decimal/currency/ordering so JSON formatting cannot false-mismatch.
     */
    public function assertQcContentMatchesReview(int $reviewId, string $qcBizDocId): void
    {
        $qcBizDocId = trim($qcBizDocId);
        abort_if($qcBizDocId === '', 422, __('api.quotation_review.val_qc_missing'));

        $review = DB::connection('procurement')->table('quotation_reviews')->where('id', $reviewId)->first(['qc_content_snapshot', 'submission_generation']);
        abort_if($review === null, 404, __('api.quotation_review.not_found'));

        $snapshot = $this->decodeQcSnapshot($review->qc_content_snapshot ?? null);
        $live = $this->readCanonicalQcContent($qcBizDocId);
        abort_if($live === null, 422, __('api.quotation_review.val_qc_content_mismatch'));
        abort_unless($live['currency'] === 'VND', 422, __('api.quotation_review.val_qc_content_mismatch'));
        abort_if($live['duplicate_row_ids'], 422, __('api.quotation_review.val_qc_content_mismatch'));

        $bravoByRow = $live['lines_by_row'];
        $snapshotLines = is_array($snapshot['lines'] ?? null) ? $snapshot['lines'] : [];
        if ($snapshotLines === []) {
            $localRowIds = array_keys($bravoByRow);
            sort($localRowIds);
            $fallbackLocal = DB::connection('procurement')->table('quotation_review_items as qri')
                ->join('quotation_items as qi', 'qi.id', '=', 'qri.selected_quotation_item_id')
                ->where('qri.quotation_review_id', $reviewId)
                ->whereNotNull('qri.selected_quotation_item_id')
                ->pluck('qi.row_id_qr')
                ->map(static fn ($id) => trim((string) $id))
                ->filter(static fn (string $id) => $id !== '')
                ->unique()
                ->sort()
                ->values()
                ->all();
            abort_if($fallbackLocal === [] || $fallbackLocal !== $localRowIds, 422, __('api.quotation_review.val_qc_content_mismatch'));
        } else {
            $expectedByRow = [];
            foreach ($snapshotLines as $line) {
                if (! is_array($line)) {
                    continue;
                }
                $rowId = trim((string) ($line['row_id_price'] ?? ''));
                if ($rowId === '') {
                    continue;
                }
                abort_if(isset($expectedByRow[$rowId]), 422, __('api.quotation_review.val_qc_content_mismatch'));
                $expectedByRow[$rowId] = [
                    'row_id_price' => $rowId,
                    'original_amount' => $this->normalizeMoney($line['original_amount'] ?? 0),
                    'original_amount3' => $this->normalizeMoney($line['original_amount3'] ?? 0),
                ];
            }

            ksort($expectedByRow);
            ksort($bravoByRow);
            abort_unless(array_keys($expectedByRow) === array_keys($bravoByRow), 422, __('api.quotation_review.val_qc_content_mismatch'));
            foreach ($expectedByRow as $rowId => $expected) {
                $actual = $bravoByRow[$rowId];
                if (
                    ! $this->moneyEquals($expected['original_amount'], $actual['original_amount'])
                    || ! $this->moneyEquals($expected['original_amount3'], $actual['original_amount3'])
                ) {
                    abort(422, __('api.quotation_review.val_qc_content_mismatch'));
                }
            }
        }

        $sum0 = $live['totals']['amount0'];
        $sum3 = $live['totals']['amount3'];
        $sum = $live['totals']['amount'];

        if (
            ! $this->moneyEquals($live['header_totals']['amount0'], $sum0)
            || ! $this->moneyEquals($live['header_totals']['amount3'], $sum3)
            || ! $this->moneyEquals($live['header_totals']['amount'], $sum)
            || ! $this->moneyEquals($live['header_totals']['original0'], $sum0)
            || ! $this->moneyEquals($live['header_totals']['original3'], $sum3)
            || ! $this->moneyEquals($live['header_totals']['original'], $sum)
        ) {
            abort(422, __('api.quotation_review.val_qc_content_mismatch'));
        }

        if (isset($snapshot['totals']) && is_array($snapshot['totals'])) {
            $t = $snapshot['totals'];
            if (
                ! $this->moneyEquals($t['amount0'] ?? 0, $sum0)
                || ! $this->moneyEquals($t['amount3'] ?? 0, $sum3)
                || ! $this->moneyEquals($t['amount'] ?? 0, $sum)
            ) {
                abort(422, __('api.quotation_review.val_qc_content_mismatch'));
            }
        }

        if (isset($snapshot['content_fingerprint']) && is_string($snapshot['content_fingerprint'])) {
            abort_unless(
                hash_equals($snapshot['content_fingerprint'], $live['content_fingerprint']),
                422,
                __('api.quotation_review.val_qc_content_mismatch')
            );
        }
    }

    /**
     * Deterministic content fingerprint for TOCTOU checks (no Bravo RowVersion on QC).
     */
    public function computeQcContentFingerprint(string $qcBizDocId): string
    {
        $live = $this->readCanonicalQcContent($qcBizDocId);
        abort_if($live === null, 422, __('api.quotation_review.val_qc_content_mismatch'));

        return $live['content_fingerprint'];
    }

    /**
     * Build VND monetary snapshot from Bravo QC details after submit sync.
     *
     * @return array{currency: string, submission_generation: int, content_fingerprint: string, lines: list<array{row_id_price: string, original_amount: float, original_amount3: float}>, totals: array{amount0: float, amount3: float, amount: float}}
     */
    public function buildQcContentSnapshot(string $qcBizDocId, int $submissionGeneration): array
    {
        $live = $this->readCanonicalQcContent($qcBizDocId);
        if ($live === null) {
            return [
                'currency' => 'VND',
                'submission_generation' => $submissionGeneration,
                'content_fingerprint' => hash('sha256', 'empty'),
                'lines' => [],
                'totals' => ['amount0' => 0.0, 'amount3' => 0.0, 'amount' => 0.0],
            ];
        }

        abort_if($live['duplicate_row_ids'], 422, __('api.quotation_review.val_qc_content_mismatch'));

        $lines = array_values($live['lines_by_row']);
        usort($lines, static fn (array $a, array $b): int => strcmp($a['row_id_price'], $b['row_id_price']));

        return [
            'currency' => 'VND',
            'submission_generation' => $submissionGeneration,
            'content_fingerprint' => $live['content_fingerprint'],
            'lines' => $lines,
            'totals' => $live['totals'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeQcSnapshot(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }

    public function normalizeMoney(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return round((float) $value, 2);
    }

    public function moneyEquals(mixed $left, mixed $right): bool
    {
        return $this->normalizeMoney($left) === $this->normalizeMoney($right);
    }

    /**
     * @return array{
     *   currency: string,
     *   duplicate_row_ids: bool,
     *   lines_by_row: array<string, array{row_id_price: string, original_amount: float, original_amount3: float}>,
     *   totals: array{amount0: float, amount3: float, amount: float},
     *   header_totals: array{amount0: float, amount3: float, amount: float, original0: float, original3: float, original: float},
     *   content_fingerprint: string
     * }|null
     */
    public function readCanonicalQcContent(string $qcBizDocId): ?array
    {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return null;
        }

        $header = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->select(['CurrencyCode', 'TotalAmount0', 'TotalAmount3', 'TotalAmount', 'TotalOriginalAmount0', 'TotalOriginalAmount3', 'TotalOriginalAmount'])
            ->first();
        if ($header === null) {
            return null;
        }

        $currency = strtoupper(trim((string) ($header->CurrencyCode ?? '')));
        if ($currency === '') {
            $currency = 'VND';
        }

        $bravoLines = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->selectRaw('
                CONVERT(VARCHAR(64), RowId_Price) AS row_id_price,
                ROUND(ISNULL(OriginalAmount, 0), 2) AS original_amount,
                ROUND(ISNULL(OriginalAmount3, 0), 2) AS original_amount3
            ')
            ->get();

        $bravoByRow = [];
        $duplicate = false;
        foreach ($bravoLines as $line) {
            $rowId = trim((string) ($line->row_id_price ?? ''));
            if ($rowId === '') {
                continue;
            }
            if (isset($bravoByRow[$rowId])) {
                $duplicate = true;
            }
            $bravoByRow[$rowId] = [
                'row_id_price' => $rowId,
                'original_amount' => $this->normalizeMoney($line->original_amount ?? 0),
                'original_amount3' => $this->normalizeMoney($line->original_amount3 ?? 0),
            ];
        }
        ksort($bravoByRow);

        $sum0 = $this->normalizeMoney(array_sum(array_column(array_values($bravoByRow), 'original_amount')));
        $sum3 = $this->normalizeMoney(array_sum(array_column(array_values($bravoByRow), 'original_amount3')));
        $sum = $this->normalizeMoney($sum0 + $sum3);

        $canonical = [
            'currency' => $currency,
            'lines' => array_values($bravoByRow),
            'totals' => [
                'amount0' => $sum0,
                'amount3' => $sum3,
                'amount' => $sum,
            ],
        ];

        return [
            'currency' => $currency,
            'duplicate_row_ids' => $duplicate,
            'lines_by_row' => $bravoByRow,
            'totals' => $canonical['totals'],
            'header_totals' => [
                'amount0' => $this->normalizeMoney($header->TotalAmount0 ?? 0),
                'amount3' => $this->normalizeMoney($header->TotalAmount3 ?? 0),
                'amount' => $this->normalizeMoney($header->TotalAmount ?? 0),
                'original0' => $this->normalizeMoney($header->TotalOriginalAmount0 ?? $sum0),
                'original3' => $this->normalizeMoney($header->TotalOriginalAmount3 ?? $sum3),
                'original' => $this->normalizeMoney($header->TotalOriginalAmount ?? $sum),
            ],
            'content_fingerprint' => hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE)),
        ];
    }

    /**
     * Assert biz_doc_id_qc is not already bound to another review.
     */
    public function assertCanonicalQcUniqueness(string $qcBizDocId, int $reviewId): void
    {
        $qcBizDocId = trim($qcBizDocId);
        if ($qcBizDocId === '') {
            return;
        }

        $other = DB::connection('procurement')->table('quotation_reviews')
            ->where('biz_doc_id_qc', $qcBizDocId)
            ->where('id', '!=', $reviewId)
            ->value('id');

        abort_if($other !== null, 409, __('api.quotation_review.val_qc_duplicate_bind'));
    }

    /**
     * Exact-set legacy QC attach. Never "newest wins".
     *
     * @param  list<string>  $rowIdsQr
     * @return array{status: 'exact'|'none'|'ambiguous', biz_doc_id: ?string}
     */
    public function resolveLegacyQcByExactRowIdPriceSet(array $rowIdsQr): array
    {
        $rowIdsQr = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $rowIdsQr
        ), static fn (string $id) => $id !== '')));

        if ($rowIdsQr === []) {
            return ['status' => 'none', 'biz_doc_id' => null];
        }

        $expectedCount = count($rowIdsQr);
        $placeholders = implode(',', array_fill(0, $expectedCount, '?'));

        $candidates = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->where('B30BizDoc.DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId_Price) IN ('.$placeholders.')', $rowIdsQr)
            ->selectRaw('CONVERT(VARCHAR(64), B30BizDocDetail.BizDocId) AS biz_doc_id')
            ->distinct()
            ->pluck('biz_doc_id')
            ->map(static fn ($id) => trim((string) $id))
            ->filter(static fn (string $id) => $id !== '')
            ->values()
            ->all();

        $exact = [];
        foreach ($candidates as $bizDocId) {
            $set = DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$bizDocId])
                ->selectRaw('CONVERT(VARCHAR(64), RowId_Price) AS row_id_price')
                ->pluck('row_id_price')
                ->map(static fn ($id) => trim((string) $id))
                ->filter(static fn (string $id) => $id !== '')
                ->unique()
                ->sort()
                ->values()
                ->all();

            $expected = $rowIdsQr;
            sort($expected);
            if ($set === $expected) {
                $exact[] = $bizDocId;
            }
        }

        if (count($exact) === 1) {
            return ['status' => 'exact', 'biz_doc_id' => $exact[0]];
        }
        if (count($exact) > 1) {
            return ['status' => 'ambiguous', 'biz_doc_id' => null];
        }

        return ['status' => 'none', 'biz_doc_id' => null];
    }

    /**
     * Bravo TX: upsert QC header + replace details + 6 totals. Rollback on any failure.
     *
     * @param  array<int, string|null>  $remarksByReviewItemId
     * @return array{biz_doc_id: string, employee_id2: ?int}
     */
    public function syncSupplierSelectionDocForSubmit(
        int $requestId,
        int $reviewId,
        int $reviewedByUserId,
        string $description,
        array $remarksByReviewItemId,
        ?string $existingQcBizDocId,
    ): array {
        $existingQcBizDocId = trim((string) ($existingQcBizDocId ?? ''));

        return DB::connection(self::BRAVO_CONNECTION)->transaction(function () use (
            $requestId,
            $reviewId,
            $reviewedByUserId,
            $description,
            $remarksByReviewItemId,
            $existingQcBizDocId,
        ): array {
            if ($existingQcBizDocId !== '') {
                $ctx = $this->readSupplierSelectionDocContext($existingQcBizDocId);
                if (! $ctx['ok']) {
                    throw new \RuntimeException('bravo_unavailable');
                }
                if (! $ctx['exists']) {
                    throw new \RuntimeException('canonical_qc_missing');
                }

                $meta = $this->updateBravoSupplierSelectionDoc(
                    $existingQcBizDocId,
                    $requestId,
                    $reviewedByUserId,
                    $description,
                );
                $this->replaceBravoSupplierSelectionDocDetails(
                    $meta['biz_doc_id'],
                    $reviewId,
                    $remarksByReviewItemId,
                );
                $this->updateSupplierSelectionDocTotals($reviewId, $meta['biz_doc_id']);

                // Resubmit always leaves QC at DocStatus 1 (awaiting L1).
                DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')
                    ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$meta['biz_doc_id']])
                    ->where('DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
                    ->update(['DocStatus' => 1]);

                return $meta;
            }

            $meta = $this->insertBravoSupplierSelectionDoc($requestId, $reviewedByUserId, $description);
            $this->insertBravoSupplierSelectionDocDetails(
                $meta['biz_doc_id'],
                $reviewId,
                $remarksByReviewItemId,
            );
            $this->updateSupplierSelectionDocTotals($reviewId, $meta['biz_doc_id']);

            return $meta;
        });
    }

    /**
     * @param  array<int, string|null>  $remarksByReviewItemId  key = quotation_review_items.id
     */
    public function insertBravoSupplierSelectionDocDetails(string $qcBizDocId, int $reviewId, array $remarksByReviewItemId = []): void
    {
        $selectedRows = DB::connection('procurement')->table('quotation_review_items as qri')
            ->join('quotation_items as qi', 'qi.id', '=', 'qri.selected_quotation_item_id')
            ->where('qri.quotation_review_id', $reviewId)
            ->whereNotNull('qri.selected_quotation_item_id')
            ->select(['qri.id as review_item_id', 'qi.row_id_qr'])
            ->get();

        $remarkByRowIdQr = [];
        foreach ($selectedRows as $row) {
            $rowIdQr = trim((string) $row->row_id_qr);
            if ($rowIdQr !== '') {
                $remarkByRowIdQr[$rowIdQr] = (string) ($remarksByReviewItemId[(int) $row->review_item_id] ?? '');
            }
        }

        $rowIdsQr = array_keys($remarkByRowIdQr);

        if ($rowIdsQr === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($rowIdsQr), '?'));
        $qrDetails = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')', $rowIdsQr)
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id_qr,
                B30BizDocDetail.ItemId               AS item_id,
                B30BizDoc.CustomerId                 AS customer_id,
                B30BizDoc.EmployeeId                 AS employee_id,
                B30BizDocDetail.Unit                 AS unit,
                B30BizDocDetail.Quantity9            AS quantity9,
                B30BizDocDetail.OriginalUnitCost     AS original_unit_cost,
                B30BizDocDetail.Amount9              AS amount_vnd,
                B30BizDocDetail.TaxCode              AS tax_code,
                B30BizDocDetail.Amount3              AS amount3_vnd,
                B30BizDoc.CurrencyCode               AS currency_code,
                B30BizDoc.ExchangeRate               AS exchange_rate
            ')
            ->get();

        foreach ($qrDetails as $detail) {
            $currencyCode = strtoupper(trim((string) ($detail->currency_code ?? '')));
            $isForeign = $currencyCode !== '' && $currencyCode !== 'VND';
            $exchangeRate = (float) ($detail->exchange_rate ?? 0);
            $originalUnitCost = $detail->original_unit_cost !== null ? (float) $detail->original_unit_cost : null;
            $unitCostVnd = $originalUnitCost !== null && $isForeign && $exchangeRate > 0
                ? round($originalUnitCost * $exchangeRate, 2)
                : $originalUnitCost;

            DB::connection(self::BRAVO_CONNECTION)->table('B30BizDocDetail')->insert([
                'BizDocId' => $qcBizDocId,
                'ItemId' => $detail->item_id,
                'CustomerId' => $detail->customer_id,
                'EmployeeId' => $detail->employee_id,
                'Unit' => $detail->unit,
                'RowId_Price' => $detail->row_id_qr,
                'Quantity9' => $detail->quantity9,
                'OriginalUnitCost' => $unitCostVnd,
                'OriginalAmount' => $detail->amount_vnd,
                'TaxCode' => $detail->tax_code,
                'OriginalAmount3' => $detail->amount3_vnd,
                'Remark' => $remarkByRowIdQr[$detail->row_id_qr] ?? '',
            ]);
        }
    }

    /**
     * Cộng tổng B30BizDoc (QC) — QC mặc định VND nên ghi đủ 6 field giống QR respond (nhánh VND):
     * TotalOriginalAmount* = TotalAmount* (thành tiền / thuế / grand).
     * Chạy lúc GỬI DUYỆT (`submit()`), sau khi insert/replace details.
     *
     * Bắt buộc có `biz_doc_id_qc` (truyền vào hoặc đã persist). Không fallback "newest QC".
     */
    public function updateSupplierSelectionDocTotals(int $reviewId, ?string $qcBizDocId = null): void
    {
        $qcBizDocId = trim((string) ($qcBizDocId ?? ''));
        if ($qcBizDocId === '') {
            $qcBizDocId = trim((string) (DB::connection('procurement')->table('quotation_reviews')->where('id', $reviewId)->value('biz_doc_id_qc') ?? ''));
        }

        if ($qcBizDocId === '') {
            return;
        }

        $totals = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->selectRaw('
                SUM(ISNULL(OriginalAmount, 0))  AS total_amount0,
                SUM(ISNULL(OriginalAmount3, 0)) AS total_amount3
            ')
            ->first();

        $totalAmount0 = round((float) ($totals->total_amount0 ?? 0), 2);
        $totalAmount3 = round((float) ($totals->total_amount3 ?? 0), 2);
        $totalAmount = round($totalAmount0 + $totalAmount3, 2);

        // QC CurrencyCode = VND → TotalOriginalAmount* trùng TotalAmount* (giống QR respond VND).
        DB::connection(self::BRAVO_CONNECTION)->table('B30BizDoc')
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qcBizDocId])
            ->update([
                'TotalOriginalAmount0' => $totalAmount0,
                'TotalAmount0' => $totalAmount0,
                'TotalOriginalAmount3' => $totalAmount3,
                'TotalAmount3' => $totalAmount3,
                'TotalOriginalAmount' => $totalAmount,
                'TotalAmount' => $totalAmount,
            ]);
    }

    /**
     * EmployeeId của PR doc gốc — chỉ trả về khi TOÀN BỘ sản phẩm của yêu cầu báo giá cùng truy về
     * DUY NHẤT 1 PR doc. Nếu yêu cầu báo giá được gộp từ nhiều PR doc khác nhau (buyer "gom" tay
     * nhiều dòng khác PR doc vào cùng 1 yêu cầu) thì trả null — không có PR doc "chính" nào để chọn.
     */
    private function resolvePrEmployeeIdForRequest(int $requestId): ?int
    {
        $rawRowIdLists = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->pluck('arr_row_id_pr');

        $rowIds = [];
        foreach ($rawRowIdLists as $raw) {
            foreach ($this->normalizeRowIds($raw) as $rowId) {
                $rowIds[$rowId] = true;
            }
        }
        $rowIds = array_keys($rowIds);
        if ($rowIds === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));
        $bizDocIds = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), RowId) IN ('.$placeholders.')', $rowIds)
            ->selectRaw('DISTINCT CONVERT(VARCHAR(64), BizDocId) AS biz_doc_id')
            ->pluck('biz_doc_id')
            ->map(static fn ($id) => trim((string) $id))
            ->filter(static fn (string $id) => $id !== '')
            ->unique()
            ->values();

        if ($bizDocIds->count() !== 1) {
            return null;
        }

        $employeeId = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$bizDocIds->first()])
            ->where('DocCode', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) { $q->where('PurHH', 1)->orWhere('PurTT', 1)->orWhere('PurNL', 1); })
            ->where('IsActive', 1)
            ->value('EmployeeId');

        return $employeeId !== null ? (int) $employeeId : null;
    }

    /**
     * Insert B30BizDocDetail (QR) từ BP detail rows của từng quotation_request_item.
     *
     * @param  list<int>  $requestItemIds
     * @return array<int, string> [quotation_request_item_id => row_id_qr]
     */
    private function syncBravoQuotationDetailsForRequestItems(string $qrBizDocId, array $requestItemIds): array
    {
        if ($requestItemIds === []) {
            return [];
        }

        $requestItemIds = array_values(array_unique(array_map(static fn ($id) => (int) $id, $requestItemIds)));
        $rowIdsByRequestItem = $this->mapRequestItemIdsToBpRowIds($requestItemIds);
        $allBpRowIds = [];
        foreach ($rowIdsByRequestItem as $bpRowIds) {
            foreach ($bpRowIds as $bpRowId) {
                $allBpRowIds[$bpRowId] = true;
            }
        }

        $this->assertBravoProductLinesByRowIds(array_keys($allBpRowIds), 'quotations');

        $sourceRowsByBpRowId = [];
        foreach ($this->fetchBpDetailRowsForQrInsert(array_keys($allBpRowIds)) as $sourceRow) {
            $sourceRowsByBpRowId[$sourceRow['row_id']] = $sourceRow;
        }

        $docDate = now();
        $result = [];
        foreach ($requestItemIds as $requestItemId) {
            $bpRowIds = $rowIdsByRequestItem[$requestItemId] ?? [];
            $bpRowId = $bpRowIds[0] ?? null;
            if ($bpRowId === null) {
                continue;
            }
            $sourceRow = $sourceRowsByBpRowId[$bpRowId] ?? null;
            if ($sourceRow === null) {
                continue;
            }
            $result[$requestItemId] = $this->insertBravoQuotationBizDocDetailRow($qrBizDocId, $sourceRow, $docDate);
        }

        return $result;
    }

    /**
     * @param  list<int>  $requestItemIds
     * @return array<int, list<string>>
     */
    private function mapRequestItemIdsToBpRowIds(array $requestItemIds): array
    {
        if ($requestItemIds === []) {
            return [];
        }

        $map = [];
        foreach (DB::connection('procurement')->table('quotation_request_items')
            ->whereIn('id', $requestItemIds)
            ->get(['id', 'arr_row_id_pr']) as $row) {
            $map[(int) $row->id] = $this->normalizeRowIds($row->arr_row_id_pr);
        }

        return $map;
    }

    /**
     * @param  array{row_id: string, item_id: ?int, unit: string, estimated_quotation_date: mixed, remark: ?string, specifications: ?string, bp_biz_doc_id: string}  $sourceRow
     */
    private function insertBravoQuotationBizDocDetailRow(string $qrBizDocId, array $sourceRow, mixed $docDate): string
    {
        DB::connection(self::BRAVO_CONNECTION)->table('B30BizDocDetail')->insert([
            'BizDocId' => $qrBizDocId,
            'DocDate' => $docDate,
            'ItemId' => $sourceRow['item_id'],
            'Unit' => $sourceRow['unit'],
            'EstimatedQuotationDate' => null,
            'BizDocId_PR' => $sourceRow['bp_biz_doc_id'],
            // Link dòng QR → dòng PR gốc (RowId của BP detail).
            'RowId_Price' => $sourceRow['row_id'],
        ]);

        $query = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$qrBizDocId])
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId_PR) = ?', [$sourceRow['bp_biz_doc_id']])
            ->where('Unit', $sourceRow['unit'])
            ->where('IsGroup', 0)
            ->where('IsActive', 1);

        if ($sourceRow['item_id'] !== null) {
            $query->where('ItemId', $sourceRow['item_id']);
        } else {
            $query->whereNull('ItemId');
        }

        $rowIdQr = trim((string) $query
            ->orderByDesc('RowId')
            ->value(DB::raw('CONVERT(VARCHAR(64), RowId)')));

        if ($rowIdQr === '') {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_supplier_not_found')],
            ]);
        }

        return $rowIdQr;
    }

    /**
     * @param  list<string>  $rowIdsQr
     */
    private function deleteBravoQuotationBizDocDetailsByRowIds(array $rowIdsQr): void
    {
        $rowIdsQr = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $rowIdsQr),
            static fn (string $id) => $id !== ''
        )));
        if ($rowIdsQr === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($rowIdsQr), '?'));
        DB::connection(self::BRAVO_CONNECTION)->statement(
            'DELETE FROM B30BizDocDetail WHERE CONVERT(VARCHAR(64), RowId) IN ('.$placeholders.')',
            $rowIdsQr
        );
    }

    private function deleteBravoQuotationBizDocHeader(string $bizDocIdQr): void
    {
        $bizDocIdQr = trim($bizDocIdQr);
        if ($bizDocIdQr === '') {
            return;
        }

        DB::connection(self::BRAVO_CONNECTION)->statement(
            'DELETE FROM B30BizDocDetail WHERE CONVERT(VARCHAR(64), BizDocId) = ?',
            [$bizDocIdQr]
        );
        DB::connection(self::BRAVO_CONNECTION)->statement(
            'DELETE FROM B30BizDoc WHERE CONVERT(VARCHAR(64), BizDocId) = ?',
            [$bizDocIdQr]
        );
    }

    /**
     * @param  list<int>  $requestItemIds
     * @param  array<int, string>  $rowIdsQrMap
     * @return list<array{quotation_request_item_id: int, status: string, created_at: mixed, row_id_qr: string}>
     */
    private function buildQuotationItemInsertRows(
        array $requestItemIds,
        string $itemStatus,
        mixed $now,
        array $rowIdsQrMap,
    ): array {
        return array_map(function (int $itemId) use ($itemStatus, $now, $rowIdsQrMap): array {
            $rowIdQr = QuotationRepository::normalizeRowIdQr($rowIdsQrMap[$itemId] ?? null);
            if ($rowIdQr === '') {
                throw ValidationException::withMessages([
                    'items' => [__('api.quotation_request.val_product_line_required')],
                ]);
            }

            return [
                'quotation_request_item_id' => $itemId,
                'status' => $itemStatus,
                'created_at' => $now,
                'row_id_qr' => $rowIdQr,
            ];
        }, $requestItemIds);
    }

    /**
     * @param  list<int>  $requestItemIds
     */
    private function assignQuotationItemsWithBravoSync(
        int $requestId,
        int $customerId,
        ?int $existingQuotationId,
        array $requestItemIds,
        string $quotationStatus,
        array $dates,
        mixed $now,
        string $itemStatus,
    ): ?string {
        if ($requestItemIds === []) {
            return null;
        }

        if ($existingQuotationId === null) {
            $quotationRow = $this->buildQuotationInsertRow(
                $requestId,
                $customerId,
                $quotationStatus,
                $dates,
                $now,
            );
            $bizDocIdQr = (string) $quotationRow['biz_doc_id_qr'];
            $rowIdsMap = $this->syncBravoQuotationDetailsForRequestItems($bizDocIdQr, $requestItemIds);
            $this->quotationRepository->insertWithItems(
                $quotationRow,
                $this->buildQuotationItemInsertRows($requestItemIds, $itemStatus, $now, $rowIdsMap),
            );

            return $bizDocIdQr;
        }

        $bizDocIdQr = $this->quotationRepository->bizDocIdQrForQuotation($existingQuotationId);
        $rowIdsMap = $bizDocIdQr !== ''
            ? $this->syncBravoQuotationDetailsForRequestItems($bizDocIdQr, $requestItemIds)
            : [];
        $this->quotationRepository->insertItemsForQuotation(
            $existingQuotationId,
            $requestItemIds,
            $now,
            $itemStatus,
            $rowIdsMap,
        );

        return null;
    }

    /**
     * @param  list<int>  $requestItemIds
     */
    private function removeQuotationItemsWithBravoSync(int $quotationId, array $requestItemIds): void
    {
        if ($requestItemIds === []) {
            return;
        }

        $bizDocIdQr = $this->quotationRepository->bizDocIdQrForQuotation($quotationId);
        $rowIdsQr = $this->quotationRepository->pluckRowIdsQrByQuotationAndRequestItemIds($quotationId, $requestItemIds);
        if ($bizDocIdQr !== '' && $rowIdsQr !== []) {
            $this->deleteBravoQuotationBizDocDetailsByRowIds($rowIdsQr);
        }

        $this->quotationRepository->deleteItemsByQuotationAndRequestItemIds($quotationId, $requestItemIds);

        if (! $this->quotationRepository->quotationHasItems($quotationId)) {
            if ($bizDocIdQr !== '') {
                $this->deleteBravoQuotationBizDocHeader($bizDocIdQr);
            }
            $this->quotationRepository->deleteByIds([$quotationId]);
        }
    }

    private function removeQuotationWithBravoSync(int $quotationId): void
    {
        $bizDocIdQr = $this->quotationRepository->bizDocIdQrForQuotation($quotationId);
        if ($bizDocIdQr !== '') {
            $this->deleteBravoQuotationBizDocHeader($bizDocIdQr);
        }

        $this->quotationRepository->deleteByIds([$quotationId]);
    }

    /**
     * @param  list<string>  $rowIds
     * @return list<array{row_id: string, item_id: ?int, unit: string, estimated_quotation_date: mixed, remark: ?string, specifications: ?string, bp_biz_doc_id: string}>
     */
    private function fetchBpDetailRowsForQrInsert(array $rowIds): array
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        if ($rowIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) {
                $q->where('B30BizDoc.PurHH', 1)->orWhere('B30BizDoc.PurTT', 1)->orWhere('B30BizDoc.PurNL', 1);
            })
            ->where('B30BizDoc.IsActive', 1)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $rowIds
            )
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                B30BizDocDetail.ItemId                         AS item_id,
                B20Item.Unit                                   AS unit,
                B30BizDocDetail.EstimatedQuotationDate         AS estimated_quotation_date,
                B30BizDocDetail.Remark                         AS remark,
                B30BizDocDetail.Specifications                 AS specifications,
                CAST(B30BizDoc.BizDocId AS NVARCHAR(64))       AS bp_biz_doc_id
            ')
            ->get()
            ->map(static function ($row): array {
                $itemId = (int) ($row->item_id ?? 0);

                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => $itemId > 0 ? $itemId : null,
                    'unit' => trim((string) ($row->unit ?? '')),
                    'estimated_quotation_date' => $row->estimated_quotation_date,
                    'remark' => $row->remark !== null ? (string) $row->remark : null,
                    'specifications' => $row->specifications !== null ? (string) $row->specifications : null,
                    'bp_biz_doc_id' => trim((string) ($row->bp_biz_doc_id ?? '')),
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== ''
                && $row['bp_biz_doc_id'] !== ''
                && ($row['item_id'] !== null || trim((string) ($row['specifications'] ?? '')) !== ''))
            ->unique('row_id')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, list<int>>  $assignmentMap
     * @return array<string, list<int>>
     */
    private function normalizeSupplierAssignmentMap(array $assignmentMap): array
    {
        $normalized = [];
        foreach ($assignmentMap as $key => $itemIds) {
            $assignmentKey = $this->supplierAssignmentKeyFromLegacyKey((string) $key);
            $merged = array_values(array_unique(array_merge(
                $normalized[$assignmentKey] ?? [],
                $itemIds
            )));
            sort($merged);
            $normalized[$assignmentKey] = $merged;
        }
        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, array{id: int, code: string}>  $quotationMap
     * @return array<string, array{id: int, code: string}>
     */
    private function normalizeSupplierQuotationMap(array $quotationMap): array
    {
        $normalized = [];
        foreach ($quotationMap as $key => $meta) {
            $assignmentKey = $this->supplierAssignmentKeyFromLegacyKey((string) $key);
            if (! isset($normalized[$assignmentKey])) {
                $normalized[$assignmentKey] = $meta;
            }
        }

        return $normalized;
    }

    private function supplierAssignmentKeyFromLegacyKey(string $key): string
    {
        $key = trim($key);
        if ($key === '' || ctype_digit($key)) {
            return $key;
        }

        $id = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.Code', $key)
            ->where('B20Customer.IsGroup', 0)
            ->where('B20Customer.IsActive', 1)
            ->value('B20Customer.Id');

        return $id !== null ? (string) (int) $id : $key;
    }

    /**
     * Ngày báo giá khi tạo mới từ thêm NCC: nháp → null; đã gửi → hôm nay, hết hạn +10 ngày.
     *
     * @return array{quote_date: ?string, expired_date: ?string}
     */
    private function quotationDatesForNewInsert(object $request): array
    {
        if ((string) $request->status === 'draft') {
            return ['quote_date' => null, 'expired_date' => null];
        }

        $quoteDate = Carbon::today()->toDateString();
        $rfqExpired = trim((string) ($request->expired_date ?? ''));
        $expiredDate = $rfqExpired !== ''
            ? Carbon::parse($rfqExpired)->toDateString()
            : Carbon::parse($quoteDate)->addDays(10)->toDateString();

        return [
            'quote_date' => $quoteDate,
            'expired_date' => $expiredDate,
        ];
    }

    /**
     * Bổ sung NCC sau khi RFQ đã gửi: chỉ thêm quotation / quotation_items, không xóa gán cũ.
     *
     * @param  array<int, array{code?: string, company_code: string, items: array<int, array{quotation_request_item_id: int}>}>  $quotationPayloads
     * @return array{request_id: int, new_company_codes: list<string>, extended_quotation_ids: list<int>}|null
     */
    private function addSuppliersToRequest(object $request, array $quotationPayloads): ?array
    {
        $requestId = (int) $request->id;
        $requestStatus = (string) $request->status;

        if (! in_array($requestStatus, self::RFQ_SUPPLIER_ADD_STATUSES, true)) {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_quotations_sync_status')],
            ]);
        }

        $this->assertValidQuotationRequestItemIdsForBravo(
            $requestId,
            $this->collectQuotationPayloadRequestItemIds($quotationPayloads),
        );

        $payloadBySupplier = [];
        foreach ($quotationPayloads as $qData) {
            $assignmentValue = trim((string) ($qData['company_code'] ?? ''));
            if ($assignmentValue === '') {
                continue;
            }
            $itemIds = array_values(array_unique(array_values(array_filter(
                array_map(static fn ($i) => (int) ($i['quotation_request_item_id'] ?? 0), $qData['items'] ?? []),
                static fn ($id) => $id > 0
            ))));
            if ($itemIds === []) {
                continue;
            }
            $customerId = ctype_digit($assignmentValue)
                ? (int) $assignmentValue
                : (int) (DB::connection(self::BRAVO_CONNECTION)
                    ->table(DB::raw('B20Customer WITH (NOLOCK)'))
                    ->where('B20Customer.Code', $assignmentValue)
                    ->where('B20Customer.IsGroup', 0)
                    ->where('B20Customer.IsActive', 1)
                    ->value('B20Customer.Id') ?? 0);
            if ($customerId <= 0) {
                throw ValidationException::withMessages([
                    'quotations' => [__('api.quotation_request.val_supplier_not_found')],
                ]);
            }
            $assignmentKey = (string) $customerId;
            $existing = $payloadBySupplier[$assignmentKey]['item_ids'] ?? [];
            $payloadBySupplier[$assignmentKey] = [
                'customer_id' => $customerId,
                'item_ids' => array_values(array_unique(array_merge($existing, $itemIds))),
            ];
        }

        if ($payloadBySupplier === []) {
            return null;
        }

        $existingAssignment = $this->normalizeSupplierAssignmentMap(
            $this->quotationRepository->groupItemsBySupplierForRequest($requestId)
        );
        $existingBySupplier = $this->normalizeSupplierQuotationMap(
            $this->quotationRepository->mapQuotationsBySupplierForRequest($requestId)
        );

        $now = now();
        $quotationStatus = $this->quotationStatusForRequest($request);
        $itemStatus = $this->lineStatusForRequestStatus($requestStatus);
        $newQuotationDates = $this->quotationDatesForNewInsert($request);
        $touchedItemIds = [];
        $newCompanyCodes = [];
        $extendedQuotationIds = [];

        foreach ($payloadBySupplier as $assignmentKey => $meta) {
            $desiredItemIds = $meta['item_ids'];
            $currentItemIds = $existingAssignment[$assignmentKey] ?? [];
            $toAdd = array_values(array_diff($desiredItemIds, $currentItemIds));

            if ($toAdd === []) {
                continue;
            }

            foreach ($toAdd as $itemId) {
                $touchedItemIds[$itemId] = true;
            }

            if (! isset($existingBySupplier[$assignmentKey])) {
                $bizDocIdQr = $this->assignQuotationItemsWithBravoSync(
                    $requestId,
                    (int) $meta['customer_id'],
                    null,
                    $toAdd,
                    $quotationStatus,
                    $newQuotationDates,
                    $now,
                    $itemStatus,
                );
                if ($bizDocIdQr !== null) {
                    $newCompanyCodes[] = $this->quotationRepository->companyCodeForBizDocId($bizDocIdQr);
                }

                continue;
            }

            $quotationId = (int) $existingBySupplier[$assignmentKey]['id'];
            $this->assignQuotationItemsWithBravoSync(
                $requestId,
                (int) $meta['customer_id'],
                $quotationId,
                $toAdd,
                $quotationStatus,
                $newQuotationDates,
                $now,
                $itemStatus,
            );
            $extendedQuotationIds[] = $quotationId;
        }

        if ($touchedItemIds !== []) {
            $this->quotationRequestRepository->touchRequestItemsUpdatedAtMany(array_keys($touchedItemIds));
            $this->recalcRequestTree($requestId);
        }

        if ($newCompanyCodes === [] && $extendedQuotationIds === []) {
            return null;
        }

        return [
            'request_id' => $requestId,
            'new_company_codes' => array_values(array_unique($newCompanyCodes)),
            'extended_quotation_ids' => array_values(array_unique($extendedQuotationIds)),
        ];
    }

    private function updateRequestQuotations(object $request, array $quotationPayloads): void
    {
        if ((string) $request->status !== QuotationStatus::SLUG_DRAFT) {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_quotations_sync_status')],
            ]);
        }

        $requestId = (int) $request->id;

        $this->assertValidQuotationRequestItemIdsForBravo(
            $requestId,
            $this->collectQuotationPayloadRequestItemIds($quotationPayloads),
        );

        $newAssignment = [];
        $payloadBySupplier = [];
        foreach ($quotationPayloads as $qData) {
            $assignmentValue = trim((string) ($qData['company_code'] ?? ''));
            if ($assignmentValue === '') {
                continue;
            }
            $customerId = ctype_digit($assignmentValue)
                ? (int) $assignmentValue
                : (int) (DB::connection(self::BRAVO_CONNECTION)
                    ->table(DB::raw('B20Customer WITH (NOLOCK)'))
                    ->where('B20Customer.Code', $assignmentValue)
                    ->where('B20Customer.IsGroup', 0)
                    ->where('B20Customer.IsActive', 1)
                    ->value('B20Customer.Id') ?? 0);
            if ($customerId <= 0) {
                throw ValidationException::withMessages([
                    'quotations' => [__('api.quotation_request.val_supplier_not_found')],
                ]);
            }
            $assignmentKey = (string) $customerId;
            $payloadBySupplier[$assignmentKey] = array_merge($qData, [
                'customer_id' => $customerId,
            ]);

            $itemIds = array_values(array_filter(
                array_map(static fn ($i) => (int) ($i['quotation_request_item_id'] ?? 0), $qData['items'] ?? []),
                static fn ($id) => $id > 0
            ));
            $itemIds = array_values(array_unique($itemIds));
            sort($itemIds);
            if ($itemIds !== []) {
                $newAssignment[$assignmentKey] = $itemIds;
            }
        }
        ksort($newAssignment);

        $existingAssignment = $this->normalizeSupplierAssignmentMap(
            $this->quotationRepository->groupItemsBySupplierForRequest($requestId)
        );
        ksort($existingAssignment);

        if ($newAssignment === $existingAssignment) {
            return;
        }

        $existingBySupplier = $this->normalizeSupplierQuotationMap(
            $this->quotationRepository->mapQuotationsBySupplierForRequest($requestId)
        );

        $now = now();
        $quotationStatus = $this->quotationStatusForRequest($request);
        $itemStatus = $this->lineStatusForRequestStatus((string) $request->status);
        $newQuotationDates = $this->quotationDatesForNewInsert($request);

        $touchedItemIds = [];

        foreach (array_diff(array_keys($existingAssignment), array_keys($newAssignment)) as $assignmentKey) {
            $meta = $existingBySupplier[$assignmentKey] ?? null;
            if ($meta !== null) {
                $this->removeQuotationWithBravoSync((int) $meta['id']);
            }
            foreach ($existingAssignment[$assignmentKey] as $itemId) {
                $touchedItemIds[$itemId] = true;
            }
        }

        foreach ($newAssignment as $assignmentKey => $newItemIds) {
            $oldItemIds = $existingAssignment[$assignmentKey] ?? [];
            $toAdd = array_values(array_diff($newItemIds, $oldItemIds));
            $toRemove = array_values(array_diff($oldItemIds, $newItemIds));

            foreach ($newItemIds as $itemId) {
                $touchedItemIds[$itemId] = true;
            }
            foreach ($oldItemIds as $itemId) {
                $touchedItemIds[$itemId] = true;
            }

            if (! isset($existingBySupplier[$assignmentKey])) {
                $qData = $payloadBySupplier[$assignmentKey] ?? [];
                $this->assignQuotationItemsWithBravoSync(
                    $requestId,
                    (int) ($qData['customer_id'] ?? $assignmentKey),
                    null,
                    $newItemIds,
                    $quotationStatus,
                    $newQuotationDates,
                    $now,
                    $itemStatus,
                );

                continue;
            }

            $quotationId = (int) $existingBySupplier[$assignmentKey]['id'];

            if ($toRemove !== []) {
                $this->removeQuotationItemsWithBravoSync($quotationId, $toRemove);
            }

            if ($toAdd !== []) {
                $qData = $payloadBySupplier[$assignmentKey] ?? [];
                $this->assignQuotationItemsWithBravoSync(
                    $requestId,
                    (int) ($qData['customer_id'] ?? $assignmentKey),
                    $quotationId,
                    $toAdd,
                    $quotationStatus,
                    $newQuotationDates,
                    $now,
                    $itemStatus,
                );
            }
        }

        if ($touchedItemIds !== []) {
            $this->quotationRequestRepository->touchRequestItemsUpdatedAtMany(array_keys($touchedItemIds));
        }
    }

    /**
     * @param  array<string, mixed>  $filters  AG Grid filter model
     */
    private function applyStepOneFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $field => $model) {
            if (! is_string($field) || ! isset(self::STEP_ONE_FILTER_COLUMNS[$field]) || ! is_array($model)) {
                continue;
            }

            $value = trim((string) ($model['filter'] ?? ''));
            if ($value === '') {
                continue;
            }

            $expr = 'CAST('.self::STEP_ONE_FILTER_COLUMNS[$field].' AS NVARCHAR(255))';
            $type = strtolower((string) ($model['type'] ?? 'contains'));

            match ($type) {
                'equals' => $query->havingRaw($expr.' = ?', [$value]),
                'notEqual' => $query->havingRaw($expr.' <> ?', [$value]),
                'startsWith' => $query->havingRaw($expr.' LIKE ?', [$value.'%']),
                'endsWith' => $query->havingRaw($expr.' LIKE ?', ['%'.$value]),
                'notContains' => $query->havingRaw($expr.' NOT LIKE ?', ['%'.$value.'%']),
                default => $query->havingRaw($expr.' LIKE ?', ['%'.$value.'%']),
            };
        }
    }

    private function collectUsedRowIds(): array
    {
        $result = [];
        foreach ($this->quotationRequestRepository->pluckArrRowIdsFromNonCancelledRequests() as $raw) {
            foreach ($this->normalizeRowIds($raw) as $id) {
                $result[$id] = true;
            }
        }

        return array_keys($result);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function assertValidRequestItems(array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => [__('api.quotation_request.val_add_items_empty')],
            ]);
        }

        $batchRowIds = [];
        foreach ($items as $index => $item) {
            $rowIds = $this->normalizeRowIds($item['arr_row_id_pr'] ?? []);
            if ($rowIds === []) {
                throw ValidationException::withMessages([
                    "items.{$index}.arr_row_id_pr" => [__('api.quotation_request.val_product_line_required')],
                ]);
            }

            foreach ($rowIds as $rowId) {
                if (isset($batchRowIds[$rowId])) {
                    throw ValidationException::withMessages([
                        'items' => [__('api.quotation_request.val_product_line_batch_duplicate')],
                    ]);
                }
                $batchRowIds[$rowId] = true;
            }
        }

        $usedRowIds = array_fill_keys($this->collectUsedRowIds(), true);
        foreach (array_keys($batchRowIds) as $rowId) {
            if (isset($usedRowIds[$rowId])) {
                throw ValidationException::withMessages([
                    'items' => [__('api.quotation_request.val_product_line_duplicate')],
                ]);
            }
        }

        $this->assertBravoProductLinesByRowIds(array_keys($batchRowIds), 'items');
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function hydrateRequestsWithRelations(array $ids): array
    {
        $requests = $this->quotationRequestRepository->findManyWithRelationsByIds($ids);

        return array_map(function (array $request): array {
            $request['items'] = $this->mergeHydratedFieldsIntoRequestItemRows(
                is_array($request['items'] ?? null) ? $request['items'] : []
            );

            return $request;
        }, $requests);
    }

    private function countGrouped(Builder $groupedQuery): int
    {
        $result = DB::connection(self::BRAVO_CONNECTION)
            ->selectOne(
                'SELECT COUNT(*) AS aggregate FROM ('.$groupedQuery->toSql().') AS sub_count',
                $groupedQuery->getBindings()
            );

        return (int) ($result->aggregate ?? 0);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function mergeHydratedFieldsIntoRequestItemRows(array $rows, string $idKey = 'id'): array
    {
        if ($rows === []) {
            return [];
        }

        $hydrated = $this->hydrateRequestItemsByIdAndRowId(array_map(static function (array $row) use ($idKey): array {
            return [
                'id' => $row[$idKey] ?? null,
                'arr_row_id_pr' => $row['arr_row_id_pr'] ?? [],
            ];
        }, $rows));

        return array_map(function (array $row) use ($hydrated, $idKey): array {
            $id = (int) ($row[$idKey] ?? 0);
            $fields = $hydrated[$id] ?? $this->emptyRequestItemFields();

            return array_merge($row, $fields);
        }, $rows);
    }

    /**
     * @return array{
     *   project_code: string,
     *   item_group_code: string,
     *   item_group_name: string,
     *   item_code: string,
     *   item_name: string,
     *   specifications: string,
     *   unit: string,
     *   quantity: float,
     *   original_amount: float,
     *   estimated_quotation_date: ?string,
     *   estimated_time_delivery: ?string,
     *   remark: ?string,
     *   project_name: string,
     *   current_quantity: ?float,
     *   request_description: string,
     *   customer_name: string,
     * }
     */
    public function resolveRequestItemFieldsFromRowIds(mixed $arrRowId): array
    {
        return $this->resolveGroupedBravoRowIds($this->normalizeRowIds($arrRowId))
            ?? $this->emptyRequestItemFields();
    }

    /**
     * Sản phẩm/nhóm hàng theo DÒNG BÁO GIÁ (QR, B30BizDocDetail) — dùng làm fallback hiển thị khi
     * dòng PR (yêu cầu hỏi hàng) gốc không gắn sản phẩm nào.
     *
     * @param  list<string>  $rowIdsQr
     * @return array<string, array{item_group_code: string, item_group_name: string, item_code: string, item_name: string, unit: string}>
     */
    public function resolveQrItemFieldsByRowIds(array $rowIdsQr): array
    {
        $result = [];
        foreach ($this->fetchQrBizDocDetailRows($rowIdsQr) as $row) {
            $result[$row['row_id']] = [
                'item_group_code' => $row['item_group_code'],
                'item_group_name' => $row['item_group_name'],
                'item_code' => $row['item_code'],
                'item_name' => $row['item_name'],
                'unit' => $row['unit'],
            ];
        }

        return $result;
    }

    /**
     * Lý do chọn NCC (`B30BizDocDetail.Remark` của phiếu QC) — chỉ tồn tại trên Bravo (không có cột
     * lưu ở `quotation_review_items`, xem `insertBravoSupplierSelectionDocDetails()`), nên phải đọc
     * ngược lại từ đây để hiển thị lúc xem lại phiếu đánh giá đã gửi duyệt/đã phê duyệt.
     * `RowId_Price` (QC) trỏ về `row_id_qr` gốc — key theo giá trị này. Nếu 1 `row_id_qr` có nhiều
     * phiếu QC (vd. gửi duyệt lại sau khi bị từ chối), lấy phiếu MỚI NHẤT (`BizDocId` lớn nhất).
     *
     * @param  list<string>  $rowIdsQr
     * @return array<string, string>
     */
    public function resolveQcRemarksByRowIdsQr(array $rowIdsQr): array
    {
        $rowIdsQr = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $rowIdsQr),
            static fn (string $id) => $id !== ''
        )));
        if ($rowIdsQr === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIdsQr), '?'));
        $rows = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->where('B30BizDoc.DocCode', self::BRAVO_SUPPLIER_SELECTION_DOC_CODE)
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId_Price) IN ('.$placeholders.')', $rowIdsQr)
            ->orderByDesc('B30BizDocDetail.BizDocId')
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId_Price) AS row_id_qr,
                B30BizDocDetail.Remark                            AS remark
            ')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $rowIdQr = trim((string) $row->row_id_qr);
            if ($rowIdQr !== '' && ! array_key_exists($rowIdQr, $result)) {
                $result[$rowIdQr] = trim((string) ($row->remark ?? ''));
            }
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function mergeHydratedQuotationRowsForInternalList(
        array $rows,
        ?array $currencyContextByBizDocId = null,
        ?string $defaultBizDocIdQr = null,
    ): array {
        $hydrated = $this->hydrateRequestItemsByIdAndRowId(array_map(static fn (array $row): array => [
            'id' => (int) ($row['quotation_request_item_id'] ?? 0),
            'arr_row_id_pr' => $row['request_arr_row_id_pr'] ?? [],
        ], $rows));

        $qrMaps = $this->loadQrBizDocDetailMaps($rows, $defaultBizDocIdQr);
        $itemIdByRequestItemId = $this->mapRequestItemIdsToBravoItemIds($rows);

        return array_map(function (array $row) use ($hydrated, $qrMaps, $itemIdByRequestItemId, $currencyContextByBizDocId, $defaultBizDocIdQr): array {
            $requestItemId = (int) ($row['quotation_request_item_id'] ?? 0);
            $fields = $hydrated[$requestItemId] ?? $this->emptyRequestItemFields();
            $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
            $itemId = $itemIdByRequestItemId[$requestItemId] ?? null;
            $qrDetailRow = $this->pickQrBizDocDetailRow(
                $rowIdQr,
                $itemId,
                $qrMaps['qrDetailsByRowId'],
                $qrMaps['qrDetailsByItemId'],
            );
            $quoteDetailRow = $this->pickQrBizDocDetailRow(
                $rowIdQr,
                $itemId,
                $qrMaps['quoteFieldsByRowId'],
                $qrMaps['quoteFieldsByItemId'],
            );
            $qrFields = $this->aggregateQrBizDocDetailRows($qrDetailRow !== null ? [$qrDetailRow] : []);
            $currencyContext = $this->resolveSupplierQuoteCurrencyContext(
                $currencyContextByBizDocId,
                $defaultBizDocIdQr
            );
            $supplierQuote = $this->applyBravoRemarkReasonFields(
                $this->aggregateSupplierQuoteFields(
                    $quoteDetailRow !== null ? [$quoteDetailRow] : [],
                    $currencyContext['exchange_rate'],
                    $currencyContext['is_foreign'],
                ),
                $row['status'] ?? null,
            );
            $supplierUnit = $row['supplier_unit'] ?? null;
            unset($row['request_arr_row_id_pr'], $row['row_id_qr'], $row['supplier_unit']);

            return array_merge($row, $supplierQuote, [
                'request_project_code' => $fields['project_code'],
                'request_item_group_code' => $qrFields['item_group_code'],
                'item_group_name' => $qrFields['item_group_name'],
                'request_item_code' => $qrFields['item_code'],
                'item_name' => $qrFields['item_name'],
                ...self::unitFields($qrFields['unit'], $supplierUnit),
                'request_pakd_estimated_quotation_date' => $qrFields['estimated_quotation_date'],
                'request_pakd_estimated_time_delivery' => $qrFields['estimated_time_delivery'],
                'request_pakd_remark' => $qrFields['remark_bp'],
                'project_name' => $qrFields['project_name'],
                'current_quantity' => $qrFields['current_quantity'],
            ]);
        }, $rows);
    }

    /**
     * Bravo's unit always wins; the supplier's unit only fills a blank one and is never written to Bravo.
     *
     * @return array{unit: string, unit_from_supplier: bool}
     */
    public static function unitFields(mixed $bravoUnit, mixed $supplierUnit): array
    {
        $unit = trim((string) $bravoUnit);

        return ['unit' => $unit !== '' ? $unit : trim((string) $supplierUnit), 'unit_from_supplier' => $unit === ''];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{exchange_rate: ?float, is_foreign: bool}>|null  $currencyContextByBizDocId
     * @return list<array<string, mixed>>
     */
    public function mergeHydratedQuotationRowsForReply(
        array $rows,
        ?array $currencyContextByBizDocId = null,
        ?string $defaultBizDocIdQr = null,
        ?string $rfqExpiredDate = null,
        ?string $quotationExpiredDate = null,
        ?string $quotationStatus = null,
    ): array {
        $hydrated = $this->hydrateRequestItemsByIdAndRowId(array_map(static fn (array $row): array => [
            'id' => (int) ($row['quotation_request_item_id'] ?? 0),
            'arr_row_id_pr' => $row['request_arr_row_id_pr'] ?? [],
        ], $rows));

        $qrMaps = $this->loadQrBizDocDetailMaps($rows, $defaultBizDocIdQr);
        $itemIdByRequestItemId = $this->mapRequestItemIdsToBravoItemIds($rows);

        return array_map(function (array $row) use (
            $hydrated,
            $qrMaps,
            $itemIdByRequestItemId,
            $currencyContextByBizDocId,
            $defaultBizDocIdQr,
            $rfqExpiredDate,
            $quotationExpiredDate,
            $quotationStatus,
        ): array {
            $requestItemId = (int) ($row['quotation_request_item_id'] ?? 0);
            $fields = $hydrated[$requestItemId] ?? $this->emptyRequestItemFields();
            $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
            $itemId = $itemIdByRequestItemId[$requestItemId] ?? null;
            $qrDetailRow = $this->pickQrBizDocDetailRow(
                $rowIdQr,
                $itemId,
                $qrMaps['qrDetailsByRowId'],
                $qrMaps['qrDetailsByItemId'],
            );
            $quoteDetailRow = $this->pickQrBizDocDetailRow(
                $rowIdQr,
                $itemId,
                $qrMaps['quoteFieldsByRowId'],
                $qrMaps['quoteFieldsByItemId'],
            );
            $qrFields = $this->aggregateQrBizDocDetailRows($qrDetailRow !== null ? [$qrDetailRow] : []);
            $currencyContext = $this->resolveSupplierQuoteCurrencyContext(
                $currencyContextByBizDocId,
                $defaultBizDocIdQr
            );
            $supplierQuote = $this->applyBravoRemarkReasonFields(
                $this->aggregateSupplierQuoteFields(
                    $quoteDetailRow !== null ? [$quoteDetailRow] : [],
                    $currencyContext['exchange_rate'],
                    $currencyContext['is_foreign'],
                ),
                $row['status'] ?? null,
            );
            $supplierUnit = $row['supplier_unit'] ?? null;
            unset($row['request_arr_row_id_pr'], $row['row_id_qr'], $row['supplier_unit']);

            $estimatedDate = $qrFields['estimated_quotation_date'] ?? null;
            $itemStatus = isset($row['status']) ? (string) $row['status'] : null;
            $canRespond = QuoteManagementRule::canRespondToLine(
                $rfqExpiredDate,
                $quotationExpiredDate,
                isset($estimatedDate) ? (string) $estimatedDate : null,
                $quotationStatus,
                $itemStatus,
            );

            return array_merge($row, $supplierQuote, [
                'item_name' => $qrFields['item_name'],
                ...self::unitFields($qrFields['unit'], $supplierUnit),
                'request_quantity' => $fields['quantity'],
                'request_original_amount' => $fields['original_amount'],
                'request_pakd_estimated_quotation_date' => $estimatedDate,
                'request_pakd_specifications' => $fields['specifications'],
                'request_pakd_remark' => $fields['remark'],
                'can_respond' => $canRespond,
                // Chỉ khóa dòng còn chờ phản hồi nhưng không còn được submit (hạn RFQ/quotation/dòng).
                'is_response_locked' => QuoteManagementRule::isAwaitingResponseStatus($itemStatus) && ! $canRespond,
            ]);
        }, $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{exchange_rate: ?float, is_foreign: bool}>|null  $currencyContextByBizDocId
     * @return list<array<string, mixed>>
     */
    public function appendSupplierQuoteFieldsFromBravo(
        array $rows,
        ?array $currencyContextByBizDocId = null,
    ): array {
        $allQrRowIds = [];
        foreach ($rows as $row) {
            $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
            if ($rowIdQr !== '') {
                $allQrRowIds[$rowIdQr] = true;
            }
        }

        $quoteFieldsByRowId = [];
        if ($allQrRowIds !== []) {
            foreach ($this->fetchQrBizDocDetailSupplierQuoteFields(array_keys($allQrRowIds)) as $detail) {
                $quoteFieldsByRowId[$detail['row_id']] = $detail;
            }
        }

        return array_map(function (array $row) use ($quoteFieldsByRowId, $currencyContextByBizDocId): array {
            $bizDocIdQr = trim((string) ($row['biz_doc_id_qr'] ?? ''));
            $currencyContext = $this->resolveSupplierQuoteCurrencyContext($currencyContextByBizDocId, $bizDocIdQr !== '' ? $bizDocIdQr : null);
            $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
            $supplierQuote = $this->applyBravoRemarkReasonFields(
                $this->aggregateSupplierQuoteFields(
                    $rowIdQr !== '' && isset($quoteFieldsByRowId[$rowIdQr])
                        ? [$quoteFieldsByRowId[$rowIdQr]]
                        : [],
                    $currencyContext['exchange_rate'],
                    $currencyContext['is_foreign'],
                ),
                $row['status'] ?? null,
            );
            unset($row['row_id_qr']);

            return array_merge($row, $supplierQuote);
        }, $rows);
    }

    /**
     * @param  array<string, array{exchange_rate: ?float, is_foreign: bool}>|null  $currencyContextByBizDocId
     * @return array{exchange_rate: ?float, is_foreign: bool}
     */
    public function resolveSupplierQuoteCurrencyContext(?array $currencyContextByBizDocId, ?string $bizDocIdQr): array
    {
        $bizDocIdQr = trim((string) $bizDocIdQr);
        $ctx = ($currencyContextByBizDocId ?? [])[$bizDocIdQr] ?? null;

        return [
            'exchange_rate' => isset($ctx['exchange_rate']) && $ctx['exchange_rate'] > 0
                ? (float) $ctx['exchange_rate']
                : null,
            'is_foreign' => (bool) ($ctx['is_foreign'] ?? false),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $details
     * @return array{
     *   specification: ?string,
     *   remark: ?string,
     *   moq: ?float,
     *   unit_price_before_tax: ?float,
     *   tax_code: ?string,
     *   vat_rate: ?float,
     *   unit_price_after_tax: ?float,
     *   tax_amount: ?float,
     *   tax_amount_vnd: ?float,
     *   total_amount: ?float,
     *   total_amount_foreign: ?float,
     * }
     */
    public function aggregateSupplierQuoteFields(array $details, ?float $exchangeRate = null, bool $isForeign = false): array
    {
        $empty = [
            'specification' => null,
            'remark' => null,
            'moq' => null,
            'unit_price_before_tax' => null,
            'tax_code' => null,
            'tax_name' => null,
            'vat_rate' => null,
            'unit_price_after_tax' => null,
            'tax_amount' => null,
            'tax_amount_vnd' => null,
            'total_amount' => null,
            'total_amount_foreign' => null,
        ];

        if ($details === []) {
            return $empty;
        }

        $moq = 0.0;
        $originalAmount9 = 0.0;
        $originalAmount3 = 0.0;
        $amount9Vnd = 0.0;
        $amount3Vnd = 0.0;
        $specification = null;
        $remark = null;
        $taxCode = null;
        $taxRate = null;
        $taxName = null;
        $unitCost = null;

        foreach ($details as $detail) {
            $moq += (float) ($detail['quantity9'] ?? 0);
            $originalAmount9 += (float) ($detail['original_amount9'] ?? 0);
            $originalAmount3 += (float) ($detail['original_amount3'] ?? 0);
            $amount9Vnd += (float) ($detail['amount9'] ?? 0);
            $amount3Vnd += (float) ($detail['amount3'] ?? 0);

            if ($specification === null && trim((string) ($detail['specification'] ?? '')) !== '') {
                $specification = trim((string) $detail['specification']);
            }
            if ($remark === null && trim((string) ($detail['remark'] ?? '')) !== '') {
                $remark = trim((string) $detail['remark']);
            }
            if ($taxCode === null && trim((string) ($detail['tax_code'] ?? '')) !== '') {
                $taxCode = trim((string) $detail['tax_code']);
                $taxRate = $detail['tax_rate'] !== null ? (float) $detail['tax_rate'] : null;
                $taxName = trim((string) ($detail['tax_name'] ?? '')) ?: null;
            }
            if ($unitCost === null && ($detail['unit_price_before_tax'] ?? null) !== null) {
                $unitCost = (float) $detail['unit_price_before_tax'];
            }
        }

        $before = $moq > 0 && $originalAmount9 > 0
            ? round($originalAmount9 / $moq, 4)
            : ($unitCost !== null && $unitCost > 0 ? $unitCost : null);
        $vat = $taxRate ?? 0.0;
        $after = $before !== null && $before > 0
            ? round($before * (1 + $vat / 100), 4)
            : null;

        $lineSubtotalForeign = $originalAmount9 > 0 ? round($originalAmount9, 2) : null;
        $lineSubtotalVnd = $amount9Vnd > 0 ? round($amount9Vnd, 2) : null;
        if ($lineSubtotalVnd === null && $lineSubtotalForeign !== null) {
            if ($isForeign && $exchangeRate !== null && $exchangeRate > 0) {
                $lineSubtotalVnd = round($lineSubtotalForeign * $exchangeRate, 2);
            } elseif (! $isForeign) {
                $lineSubtotalVnd = $lineSubtotalForeign;
            }
        }

        $taxAmountForeign = $originalAmount3 > 0 ? round($originalAmount3, 2) : null;
        $taxAmountVnd = $amount3Vnd > 0 ? round($amount3Vnd, 2) : null;
        if ($taxAmountVnd === null && $taxAmountForeign !== null) {
            if ($isForeign && $exchangeRate !== null && $exchangeRate > 0) {
                $taxAmountVnd = round($taxAmountForeign * $exchangeRate, 2);
            } elseif (! $isForeign) {
                $taxAmountVnd = $taxAmountForeign;
            }
        }

        return [
            'specification' => $specification,
            'remark' => $remark,
            'moq' => $moq > 0 ? $moq : null,
            'unit_price_before_tax' => $before,
            'tax_code' => $taxCode,
            'tax_name' => $taxName,
            'vat_rate' => $taxRate,
            'unit_price_after_tax' => $after,
            'tax_amount' => $taxAmountForeign,
            'tax_amount_vnd' => $taxAmountVnd,
            'total_amount' => $lineSubtotalVnd,
            'total_amount_foreign' => $isForeign ? $lineSubtotalForeign : null,
        ];
    }

    /**
     * Map B30BizDocDetail.Remark to virtual FE fields by quotation line status.
     *
     * @return array{remark: ?string, no_quote_reason: ?string, return_reason: ?string, cancel_reason: ?string}
     */
    public function mapBravoRemarkToReasonFields(?string $statusSlug, ?string $bravoRemark): array
    {
        $text = trim((string) ($bravoRemark ?? ''));
        $fields = [
            'remark' => null,
            'no_quote_reason' => null,
            'return_reason' => null,
            'cancel_reason' => null,
        ];

        if ($text === '') {
            return $fields;
        }

        return match (trim((string) ($statusSlug ?? ''))) {
            QuotationStatus::SLUG_NO_QUOTE => array_merge($fields, ['no_quote_reason' => $text]),
            QuotationStatus::SLUG_RETURNED => array_merge($fields, ['return_reason' => $text]),
            QuotationStatus::SLUG_CANCELLED => array_merge($fields, ['cancel_reason' => $text]),
            default => array_merge($fields, ['remark' => $text]),
        };
    }

    /**
     * @param  array<string, mixed>  $supplierQuote
     * @return array<string, mixed>
     */
    public function applyBravoRemarkReasonFields(array $supplierQuote, ?string $statusSlug): array
    {
        $mapped = $this->mapBravoRemarkToReasonFields($statusSlug, $supplierQuote['remark'] ?? null);
        unset($supplierQuote['remark']);

        return array_merge($supplierQuote, $mapped);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $searchableFields
     * @return list<array<string, mixed>>
     */
    public function applyHydratedItemSearch(array $items, ?string $search, array $searchableFields): array
    {
        if ($search === null || $search === '') {
            return $items;
        }

        $needle = mb_strtolower($search);

        return array_values(array_filter($items, static function (array $item) use ($needle, $searchableFields): bool {
            foreach ($searchableFields as $field) {
                $value = mb_strtolower(trim((string) ($item[$field] ?? '')));
                if ($value !== '' && str_contains($value, $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $allowedFields
     * @return list<array<string, mixed>>
     */
    public function applyHydratedItemFilters(array $items, array $filters, array $allowedFields): array
    {
        if ($filters === []) {
            return $items;
        }

        foreach ($filters as $field => $model) {
            if (! is_string($field) || ! in_array($field, $allowedFields, true) || ! is_array($model)) {
                continue;
            }

            $value = mb_strtolower(trim((string) ($model['filter'] ?? '')));
            if ($value === '') {
                continue;
            }

            $type = strtolower((string) ($model['type'] ?? 'contains'));

            $items = array_values(array_filter($items, static function (array $item) use ($field, $value, $type): bool {
                $haystack = mb_strtolower(trim((string) ($item[$field] ?? '')));

                return match ($type) {
                    'equals' => $haystack === $value,
                    'notEqual' => $haystack !== $value,
                    'startsWith' => str_starts_with($haystack, $value),
                    'endsWith' => str_ends_with($haystack, $value),
                    'notContains' => ! str_contains($haystack, $value),
                    default => str_contains($haystack, $value),
                };
            }));
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<string>  $sortableFields
     * @return list<array<string, mixed>>
     */
    public function applyHydratedItemSort(array $items, ?string $sort, string $order, array $sortableFields): array
    {
        if ($sort === null || ! in_array($sort, $sortableFields, true)) {
            return $items;
        }

        $direction = $order === 'desc' ? -1 : 1;

        usort($items, static function (array $a, array $b) use ($sort, $direction): int {
            $left = $a[$sort] ?? null;
            $right = $b[$sort] ?? null;

            if (is_numeric($left) && is_numeric($right)) {
                return $direction * ((float) $left <=> (float) $right);
            }

            return $direction * strcmp((string) $left, (string) $right);
        });

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function appendOriginNames(array $items): array
    {
        if ($items === []) {
            return $items;
        }

        $lookup = app(LookupService::class);

        return array_map(static function (array $row) use ($lookup): array {
            $row['origin_name'] = $lookup->originName($row['origin'] ?? null);

            return $row;
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginateHydratedItems(array $items, int $page, int $perPage): array
    {
        $total = count($items);
        $offset = max(0, ($page - 1) * $perPage);

        return [
            'items' => array_slice($items, $offset, $perPage),
            'total' => $total,
        ];
    }

    /**
     * @param  array<int, array{company_code?: string, items?: array<int, array{quotation_request_item_id?: int}>}>  $quotationPayloads
     * @return list<int>
     */
    private function collectQuotationPayloadRequestItemIds(array $quotationPayloads): array
    {
        $itemIds = [];
        foreach ($quotationPayloads as $qData) {
            foreach ($qData['items'] ?? [] as $item) {
                $id = (int) ($item['quotation_request_item_id'] ?? 0);
                if ($id > 0) {
                    $itemIds[$id] = true;
                }
            }
        }

        return array_keys($itemIds);
    }

    /**
     * @param  list<int>  $requestItemIds
     */
    private function assertValidQuotationRequestItemIdsForBravo(int $requestId, array $requestItemIds): void
    {
        $requestItemIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $requestItemIds),
            static fn ($id) => $id > 0
        )));
        if ($requestItemIds === []) {
            return;
        }

        $rows = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->whereIn('id', $requestItemIds)
            ->get(['id', 'arr_row_id_pr']);

        if ($rows->count() !== count($requestItemIds)) {
            throw ValidationException::withMessages([
                'quotations' => [__('api.quotation_request.val_item_missing')],
            ]);
        }

        $rowIds = [];
        foreach ($rows as $row) {
            $normalized = $this->normalizeRowIds($row->arr_row_id_pr);
            if ($normalized === []) {
                throw ValidationException::withMessages([
                    'quotations' => [__('api.quotation_request.val_product_line_required')],
                ]);
            }
            foreach ($normalized as $rowId) {
                $rowIds[$rowId] = true;
            }
        }

        $this->assertBravoProductLinesByRowIds(array_keys($rowIds), 'quotations');
    }

    /**
     * @param  list<string>  $rowIds
     */
    private function assertBravoProductLinesByRowIds(array $rowIds, string $field = 'quotations'): void
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        if ($rowIds === []) {
            throw ValidationException::withMessages([
                $field => [__('api.quotation_request.val_product_line_required')],
            ]);
        }

        $classified = $this->classifyProductLineRowIds($rowIds);
        if ($classified['not_found'] !== []) {
            throw ValidationException::withMessages([
                $field => [__('api.quotation_request.val_product_line_not_found')],
            ]);
        }

        if ($classified['missing_product'] !== []) {
            throw ValidationException::withMessages([
                $field => [__('api.quotation_request.val_product_line_product_missing')],
            ]);
        }
    }

    /**
     * @param  list<string>  $rowIds
     * @return array{not_found: list<string>, missing_product: list<string>}
     */
    private function classifyProductLineRowIds(array $rowIds): array
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        $notFound = [];
        $missingProduct = [];

        if ($rowIds === []) {
            return [
                'not_found' => [],
                'missing_product' => [],
            ];
        }

        $bpRows = $this->fetchBpDetailRowsForClassification($rowIds);
        $bpByRowId = [];
        foreach ($bpRows as $row) {
            $bpByRowId[$row['row_id']] = $row;
        }

        foreach ($rowIds as $rowId) {
            if (! isset($bpByRowId[$rowId])) {
                $notFound[] = $rowId;

                continue;
            }

            $hasProduct = (int) ($bpByRowId[$rowId]['item_id'] ?? 0) > 0;
            $hasSpecifications = $bpByRowId[$rowId]['specifications'] !== '';
            if (! $hasProduct && ! $hasSpecifications) {
                $missingProduct[] = $rowId;
            }
        }

        return [
            'not_found' => $notFound,
            'missing_product' => $missingProduct,
        ];
    }

    /**
     * @param  list<string>  $rowIds
     * @return list<array{row_id: string, item_id: int, specifications: string}>
     */
    private function fetchBpDetailRowsForClassification(array $rowIds): array
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        if ($rowIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) {
                $q->where('B30BizDoc.PurHH', 1)->orWhere('B30BizDoc.PurTT', 1)->orWhere('B30BizDoc.PurNL', 1);
            })
            ->where('B30BizDoc.IsActive', 1)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $rowIds
            )
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                B30BizDocDetail.ItemId AS item_id,
                B30BizDocDetail.Specifications AS specifications
            ')
            ->get()
            ->map(static function ($row): array {
                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => (int) ($row->item_id ?? 0),
                    'specifications' => trim((string) ($row->specifications ?? '')),
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== '')
            ->unique('row_id')
            ->values()
            ->all();
    }

    /**
     * @param  list<array{id?: int|string, arr_row_id_pr: mixed}>  $items
     * @return array<int, array<string, mixed>>
     */
    private function hydrateRequestItemsByIdAndRowId(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $allRowIds = [];
        foreach ($items as $item) {
            foreach ($this->normalizeRowIds($item['arr_row_id_pr'] ?? []) as $rowId) {
                $allRowIds[$rowId] = true;
            }
        }

        $detailsByRowId = [];
        if ($allRowIds !== []) {
            foreach ($this->fetchBravoDetailRows(array_keys($allRowIds)) as $detail) {
                $detailsByRowId[$detail['row_id']] = $detail;
            }
        }

        $result = [];
        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id < 1) {
                continue;
            }

            $rowIds = $this->normalizeRowIds($item['arr_row_id_pr'] ?? []);
            $details = [];
            foreach ($rowIds as $rowId) {
                if (isset($detailsByRowId[$rowId])) {
                    $details[] = $detailsByRowId[$rowId];
                }
            }

            $aggregated = $this->aggregateBravoDetailRows($details, $rowIds);
            if ($aggregated !== null) {
                $result[$id] = $aggregated;
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $rowIds
     * @return array<string, mixed>|null
     */
    private function resolveGroupedBravoRowIds(array $rowIds): ?array
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        if ($rowIds === []) {
            return null;
        }

        $details = $this->fetchBravoDetailRows($rowIds);
        if ($details === []) {
            return null;
        }

        return $this->aggregateBravoDetailRows($details, $rowIds);
    }

    /**
     * @return array{
     *   project_code: string,
     *   item_group_code: string,
     *   item_group_name: string,
     *   item_code: string,
     *   item_name: string,
     *   specifications: string,
     *   unit: string,
     *   quantity: float,
     *   original_amount: float,
     *   estimated_quotation_date: ?string,
     *   estimated_time_delivery: ?string,
     *   remark: ?string,
     *   project_name: string,
     *   current_quantity: ?float,
     *   request_description: string,
     *   customer_name: string,
     * }
     */
    private function emptyRequestItemFields(): array
    {
        return [
            'project_code' => '',
            'item_group_code' => '',
            'item_group_name' => '',
            'item_code' => '',
            'item_name' => '',
            'specifications' => '',
            'unit' => '',
            'quantity' => 0.0,
            'original_amount' => 0.0,
            'estimated_quotation_date' => null,
            'estimated_time_delivery' => null,
            'remark' => null,
            'project_name' => '',
            'current_quantity' => null,
            'request_description' => '',
            'customer_name' => '',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *   qrDetailsByRowId: array<string, array<string, mixed>>,
     *   quoteFieldsByRowId: array<string, array<string, mixed>>,
     *   qrDetailsByItemId: array<string, array<string, mixed>>,
     *   quoteFieldsByItemId: array<string, array<string, mixed>>,
     * }
     */
    private function loadQrBizDocDetailMaps(array $rows, ?string $defaultBizDocIdQr = null): array
    {
        $qrDetailsByRowId = [];
        $quoteFieldsByRowId = [];
        $qrDetailsByItemId = [];
        $quoteFieldsByItemId = [];

        $bizDocIdQr = trim((string) ($defaultBizDocIdQr ?? ''));
        if ($bizDocIdQr !== '') {
            foreach ($this->fetchQrBizDocDetailRowsForBizDoc($bizDocIdQr) as $detail) {
                $qrDetailsByRowId[$detail['row_id']] = $detail;
                $itemId = trim((string) ($detail['item_id'] ?? ''));
                if ($itemId !== '') {
                    $qrDetailsByItemId[$itemId] = $detail;
                }
            }
            foreach ($this->fetchQrBizDocDetailSupplierQuoteFieldsForBizDoc($bizDocIdQr) as $detail) {
                $quoteFieldsByRowId[$detail['row_id']] = $detail;
                $itemId = trim((string) ($detail['item_id'] ?? ''));
                if ($itemId !== '') {
                    $quoteFieldsByItemId[$itemId] = $detail;
                }
            }
        }

        $missingRowIds = [];
        foreach ($rows as $row) {
            $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
            if ($rowIdQr !== '' && ! isset($quoteFieldsByRowId[$rowIdQr])) {
                $missingRowIds[$rowIdQr] = true;
            }
        }

        if ($missingRowIds !== []) {
            foreach ($this->fetchQrBizDocDetailRows(array_keys($missingRowIds)) as $detail) {
                $qrDetailsByRowId[$detail['row_id']] = $detail;
                $itemId = trim((string) ($detail['item_id'] ?? ''));
                if ($itemId !== '') {
                    $qrDetailsByItemId[$itemId] = $detail;
                }
            }
            foreach ($this->fetchQrBizDocDetailSupplierQuoteFields(array_keys($missingRowIds)) as $detail) {
                $quoteFieldsByRowId[$detail['row_id']] = $detail;
                $itemId = trim((string) ($detail['item_id'] ?? ''));
                if ($itemId !== '') {
                    $quoteFieldsByItemId[$itemId] = $detail;
                }
            }
        } elseif ($bizDocIdQr === '') {
            $allQrRowIds = [];
            foreach ($rows as $row) {
                $rowIdQr = QuotationRepository::normalizeRowIdQr($row['row_id_qr'] ?? null);
                if ($rowIdQr !== '') {
                    $allQrRowIds[$rowIdQr] = true;
                }
            }
            if ($allQrRowIds !== []) {
                foreach ($this->fetchQrBizDocDetailRows(array_keys($allQrRowIds)) as $detail) {
                    $qrDetailsByRowId[$detail['row_id']] = $detail;
                    $itemId = trim((string) ($detail['item_id'] ?? ''));
                    if ($itemId !== '') {
                        $qrDetailsByItemId[$itemId] = $detail;
                    }
                }
                foreach ($this->fetchQrBizDocDetailSupplierQuoteFields(array_keys($allQrRowIds)) as $detail) {
                    $quoteFieldsByRowId[$detail['row_id']] = $detail;
                    $itemId = trim((string) ($detail['item_id'] ?? ''));
                    if ($itemId !== '') {
                        $quoteFieldsByItemId[$itemId] = $detail;
                    }
                }
            }
        }

        return [
            'qrDetailsByRowId' => $qrDetailsByRowId,
            'quoteFieldsByRowId' => $quoteFieldsByRowId,
            'qrDetailsByItemId' => $qrDetailsByItemId,
            'quoteFieldsByItemId' => $quoteFieldsByItemId,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function mapRequestItemIdsToBravoItemIds(array $rows): array
    {
        $bpRowIdsByRequestItemId = [];
        $allBpRowIds = [];

        foreach ($rows as $row) {
            $requestItemId = (int) ($row['quotation_request_item_id'] ?? 0);
            if ($requestItemId < 1) {
                continue;
            }

            $bpRowIds = $this->normalizeRowIds($row['request_arr_row_id_pr'] ?? []);
            if ($bpRowIds === []) {
                continue;
            }

            $bpRowIdsByRequestItemId[$requestItemId] = $bpRowIds[0];
            $allBpRowIds[$bpRowIds[0]] = true;
        }

        if ($allBpRowIds === []) {
            return [];
        }

        $itemIdByBpRowId = $this->fetchBpItemIdsByRowIds(array_keys($allBpRowIds));
        $result = [];

        foreach ($bpRowIdsByRequestItemId as $requestItemId => $bpRowId) {
            $itemId = trim((string) ($itemIdByBpRowId[$bpRowId] ?? ''));
            if ($itemId !== '') {
                $result[$requestItemId] = $itemId;
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $bpRowIds
     * @return array<string, string>
     */
    private function fetchBpItemIdsByRowIds(array $bpRowIds): array
    {
        $bpRowIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $bpRowIds),
            static fn (string $id) => $id !== ''
        )));
        if ($bpRowIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($bpRowIds), '?'));

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $bpRowIds
            )
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                CONVERT(VARCHAR(64), B30BizDocDetail.ItemId) AS item_id
            ')
            ->get()
            ->mapWithKeys(static function ($row): array {
                $bpRowId = trim((string) ($row->row_id ?? ''));
                $itemId = trim((string) ($row->item_id ?? ''));

                return $bpRowId !== '' && $itemId !== '' ? [$bpRowId => $itemId] : [];
            })
            ->all();
    }

    /**
     * @param  array<string, array<string, mixed>>  $byRowId
     * @param  array<string, array<string, mixed>>  $byItemId
     * @return array<string, mixed>|null
     */
    private function pickQrBizDocDetailRow(
        string $rowIdQr,
        ?string $itemId,
        array $byRowId,
        array $byItemId,
    ): ?array {
        if ($rowIdQr !== '' && isset($byRowId[$rowIdQr])) {
            return $byRowId[$rowIdQr];
        }

        $itemId = trim((string) ($itemId ?? ''));
        if ($itemId !== '' && isset($byItemId[$itemId])) {
            return $byItemId[$itemId];
        }

        return null;
    }

    /**
     * @return list<array{row_id: string, estimated_quotation_date: ?string, remark_bp: ?string, specifications_bp: ?string, item_code: string, item_name: string, item_group_code: string, item_group_name: string, unit: string}>
     */
    private function fetchQrBizDocDetailRowsForBizDoc(string $bizDocIdQr): array
    {
        $bizDocIdQr = trim($bizDocIdQr);
        if ($bizDocIdQr === '') {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
            ->leftJoin(DB::raw('B20Product WITH (NOLOCK)'), 'B30BizDocDetail.ProductId', '=', 'B20Product.Id')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->whereRaw('CAST(B30BizDoc.BizDocId AS NVARCHAR(64)) = ?', [$bizDocIdQr])
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                CONVERT(VARCHAR(64), B30BizDocDetail.ItemId) AS item_id,
                B30BizDocDetail.EstimatedQuotationDate         AS estimated_quotation_date,
                B30BizDocDetail.EstimatedTimeDelivery          AS estimated_time_delivery,
                B30BizDocDetail.Remark                         AS remark_bp,
                B30BizDocDetail.Specifications                 AS specifications_bp,
                B20Item.code                                   AS item_code,
                B20Item.Name                                   AS item_name,
                B20ItemGroup.code                              AS item_group_code,
                B20ItemGroup.Name                              AS item_group_name,
                B30BizDocDetail.Unit                           AS unit,
                B20Product.Name                                AS project_name,
                B30BizDocDetail.CurrentQuantity                AS current_quantity
            ')
            ->get()
            ->map(static function ($row): array {
                $estimatedDate = $row->estimated_quotation_date;
                if ($estimatedDate instanceof \DateTimeInterface) {
                    $estimatedDate = $estimatedDate->format('Y-m-d');
                } elseif ($estimatedDate !== null) {
                    $estimatedDate = trim((string) $estimatedDate);
                    $estimatedDate = $estimatedDate === '' ? null : $estimatedDate;
                }

                $estimatedDelivery = $row->estimated_time_delivery;
                if ($estimatedDelivery instanceof \DateTimeInterface) {
                    $estimatedDelivery = $estimatedDelivery->format('Y-m-d');
                } elseif ($estimatedDelivery !== null) {
                    $estimatedDelivery = trim((string) $estimatedDelivery);
                    $estimatedDelivery = $estimatedDelivery === '' ? null : $estimatedDelivery;
                }

                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => trim((string) ($row->item_id ?? '')) ?: null,
                    'estimated_quotation_date' => $estimatedDate,
                    'estimated_time_delivery' => $estimatedDelivery,
                    'remark_bp' => $row->remark_bp !== null ? trim((string) $row->remark_bp) : null,
                    'specifications_bp' => $row->specifications_bp !== null ? trim((string) $row->specifications_bp) : null,
                    'item_code' => trim((string) ($row->item_code ?? '')),
                    'item_name' => trim((string) ($row->item_name ?? '')),
                    'item_group_code' => trim((string) ($row->item_group_code ?? '')),
                    'item_group_name' => trim((string) ($row->item_group_name ?? '')),
                    'unit' => trim((string) ($row->unit ?? '')),
                    'project_name' => trim((string) ($row->project_name ?? '')),
                    'current_quantity' => $row->current_quantity !== null ? (float) $row->current_quantity : null,
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *   row_id: string,
     *   item_id: ?string,
     *   specification: ?string,
     *   remark: ?string,
     *   quantity9: ?float,
     *   unit_price_before_tax: ?float,
     *   original_amount9: ?float,
     *   original_amount3: ?float,
     *   amount9: ?float,
     *   amount3: ?float,
     *   tax_code: ?string,
     *   tax_rate: ?float,
     *   tax_name: ?string,
     * }>
     */
    private function fetchQrBizDocDetailSupplierQuoteFieldsForBizDoc(string $bizDocIdQr): array
    {
        $bizDocIdQr = trim($bizDocIdQr);
        if ($bizDocIdQr === '') {
            return [];
        }

        $lang = strtolower(trim((string) app()->getLocale())) === 'en' ? 'en' : 'vi';
        $taxNameCol = $lang === 'en' ? 'B20Tax.Name2' : 'B20Tax.Name';

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Tax WITH (NOLOCK)'), 'B30BizDocDetail.TaxCode', '=', 'B20Tax.Code')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->whereRaw('CAST(B30BizDoc.BizDocId AS NVARCHAR(64)) = ?', [$bizDocIdQr])
            ->selectRaw("
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                CONVERT(VARCHAR(64), B30BizDocDetail.ItemId) AS item_id,
                B30BizDocDetail.Specifications                 AS specification,
                B30BizDocDetail.Remark                         AS remark,
                B30BizDocDetail.Quantity9                      AS quantity9,
                B30BizDocDetail.OriginalUnitCost               AS unit_price_before_tax,
                B30BizDocDetail.OriginalAmount9                  AS original_amount9,
                B30BizDocDetail.OriginalAmount3                  AS original_amount3,
                B30BizDocDetail.Amount9                        AS amount9,
                B30BizDocDetail.Amount3                        AS amount3,
                B30BizDocDetail.TaxCode                        AS tax_code,
                B20Tax.Rate                                    AS tax_rate,
                {$taxNameCol}                                  AS tax_name
            ")
            ->get()
            ->map(static function ($row): array {
                $taxCode = $row->tax_code !== null ? trim((string) $row->tax_code) : null;

                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => trim((string) ($row->item_id ?? '')) ?: null,
                    'specification' => $row->specification !== null ? trim((string) $row->specification) : null,
                    'remark' => $row->remark !== null ? trim((string) $row->remark) : null,
                    'quantity9' => $row->quantity9 !== null ? (float) $row->quantity9 : null,
                    'unit_price_before_tax' => $row->unit_price_before_tax !== null ? (float) $row->unit_price_before_tax : null,
                    'original_amount9' => $row->original_amount9 !== null ? (float) $row->original_amount9 : null,
                    'original_amount3' => $row->original_amount3 !== null ? (float) $row->original_amount3 : null,
                    'amount9' => $row->amount9 !== null ? (float) $row->amount9 : null,
                    'amount3' => $row->amount3 !== null ? (float) $row->amount3 : null,
                    'tax_code' => $taxCode !== '' ? $taxCode : null,
                    'tax_rate' => $row->tax_rate !== null ? (float) $row->tax_rate : null,
                    'tax_name' => $row->tax_name !== null ? trim((string) $row->tax_name) : null,
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== '')
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $rowIdsQr
     * @return list<array{row_id: string, item_id: ?string, estimated_quotation_date: ?string, remark_bp: ?string, specifications_bp: ?string, item_code: string, item_name: string, item_group_code: string, item_group_name: string, unit: string}>
     */
    private function fetchQrBizDocDetailRows(array $rowIdsQr): array
    {
        $rowIdsQr = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $rowIdsQr),
            static fn (string $id) => $id !== ''
        )));
        if ($rowIdsQr === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIdsQr), '?'));

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
            ->leftJoin(DB::raw('B20Product WITH (NOLOCK)'), 'B30BizDocDetail.ProductId', '=', 'B20Product.Id')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $rowIdsQr
            )
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                CONVERT(VARCHAR(64), B30BizDocDetail.ItemId) AS item_id,
                B30BizDocDetail.EstimatedQuotationDate         AS estimated_quotation_date,
                B30BizDocDetail.EstimatedTimeDelivery          AS estimated_time_delivery,
                B30BizDocDetail.Remark                         AS remark_bp,
                B30BizDocDetail.Specifications                 AS specifications_bp,
                B20Item.code                                   AS item_code,
                B20Item.Name                                   AS item_name,
                B20ItemGroup.code                              AS item_group_code,
                B20ItemGroup.Name                              AS item_group_name,
                B30BizDocDetail.Unit                           AS unit,
                B20Product.Name                                AS project_name,
                B30BizDocDetail.CurrentQuantity                AS current_quantity
            ')
            ->get()
            ->map(static function ($row): array {
                $estimatedDate = $row->estimated_quotation_date;
                if ($estimatedDate instanceof \DateTimeInterface) {
                    $estimatedDate = $estimatedDate->format('Y-m-d');
                } elseif ($estimatedDate !== null) {
                    $estimatedDate = trim((string) $estimatedDate);
                    $estimatedDate = $estimatedDate === '' ? null : $estimatedDate;
                }

                $estimatedDelivery = $row->estimated_time_delivery;
                if ($estimatedDelivery instanceof \DateTimeInterface) {
                    $estimatedDelivery = $estimatedDelivery->format('Y-m-d');
                } elseif ($estimatedDelivery !== null) {
                    $estimatedDelivery = trim((string) $estimatedDelivery);
                    $estimatedDelivery = $estimatedDelivery === '' ? null : $estimatedDelivery;
                }

                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => trim((string) ($row->item_id ?? '')) ?: null,
                    'estimated_quotation_date' => $estimatedDate,
                    'estimated_time_delivery' => $estimatedDelivery,
                    'remark_bp' => $row->remark_bp !== null ? trim((string) $row->remark_bp) : null,
                    'specifications_bp' => $row->specifications_bp !== null ? trim((string) $row->specifications_bp) : null,
                    'item_code' => trim((string) ($row->item_code ?? '')),
                    'item_name' => trim((string) ($row->item_name ?? '')),
                    'item_group_code' => trim((string) ($row->item_group_code ?? '')),
                    'item_group_name' => trim((string) ($row->item_group_name ?? '')),
                    'unit' => trim((string) ($row->unit ?? '')),
                    'project_name' => trim((string) ($row->project_name ?? '')),
                    'current_quantity' => $row->current_quantity !== null ? (float) $row->current_quantity : null,
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== '')
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $rowIdsQr
     * @return list<array{
     *   row_id: string,
     *   item_id: ?string,
     *   specification: ?string,
     *   remark: ?string,
     *   quantity9: ?float,
     *   unit_price_before_tax: ?float,
     *   original_amount9: ?float,
     *   original_amount3: ?float,
     *   amount9: ?float,
     *   tax_code: ?string,
     *   tax_rate: ?float,
     * }>
     */
    private function fetchQrBizDocDetailSupplierQuoteFields(array $rowIdsQr): array
    {
        $rowIdsQr = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $rowIdsQr),
            static fn (string $id) => $id !== ''
        )));
        if ($rowIdsQr === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIdsQr), '?'));
        $lang = strtolower(trim((string) app()->getLocale())) === 'en' ? 'en' : 'vi';
        $taxNameCol = $lang === 'en' ? 'B20Tax.Name2' : 'B20Tax.Name';

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Tax WITH (NOLOCK)'), 'B30BizDocDetail.TaxCode', '=', 'B20Tax.Code')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', self::BRAVO_QUOTATION_REQUEST_DOC_CODE)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $rowIdsQr
            )
            ->selectRaw("
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                CONVERT(VARCHAR(64), B30BizDocDetail.ItemId) AS item_id,
                B30BizDocDetail.Specifications                 AS specification,
                B30BizDocDetail.Remark                         AS remark,
                B30BizDocDetail.Quantity9                      AS quantity9,
                B30BizDocDetail.OriginalUnitCost               AS unit_price_before_tax,
                B30BizDocDetail.OriginalAmount9                  AS original_amount9,
                B30BizDocDetail.OriginalAmount3                  AS original_amount3,
                B30BizDocDetail.Amount9                        AS amount9,
                B30BizDocDetail.Amount3                        AS amount3,
                B30BizDocDetail.TaxCode                        AS tax_code,
                B20Tax.Rate                                    AS tax_rate,
                {$taxNameCol}                                  AS tax_name
            ")
            ->get()
            ->map(static function ($row): array {
                $taxCode = $row->tax_code !== null ? trim((string) $row->tax_code) : null;

                return [
                    'row_id' => trim((string) $row->row_id),
                    'item_id' => trim((string) ($row->item_id ?? '')) ?: null,
                    'specification' => $row->specification !== null ? trim((string) $row->specification) : null,
                    'remark' => $row->remark !== null ? trim((string) $row->remark) : null,
                    'quantity9' => $row->quantity9 !== null ? (float) $row->quantity9 : null,
                    'unit_price_before_tax' => $row->unit_price_before_tax !== null ? (float) $row->unit_price_before_tax : null,
                    'original_amount9' => $row->original_amount9 !== null ? (float) $row->original_amount9 : null,
                    'original_amount3' => $row->original_amount3 !== null ? (float) $row->original_amount3 : null,
                    'amount9' => $row->amount9 !== null ? (float) $row->amount9 : null,
                    'amount3' => $row->amount3 !== null ? (float) $row->amount3 : null,
                    'tax_code' => $taxCode !== '' ? $taxCode : null,
                    'tax_rate' => $row->tax_rate !== null ? (float) $row->tax_rate : null,
                    'tax_name' => $row->tax_name !== null ? trim((string) $row->tax_name) : null,
                ];
            })
            ->filter(static fn (array $row): bool => $row['row_id'] !== '')
            ->values()
            ->all();
    }

    /**
     * @param  list<array{row_id: string, estimated_quotation_date: ?string, remark_bp: ?string, specifications_bp: ?string, item_code?: string, item_name?: string, item_group_code?: string, item_group_name?: string, unit?: string}>  $details
     * @return array{estimated_quotation_date: ?string, remark_bp: ?string, specifications_bp: ?string, item_code: string, item_name: string, item_group_code: string, item_group_name: string, unit: string}
     */
    private function aggregateQrBizDocDetailRows(array $details): array
    {
        if ($details === []) {
            return [
                'estimated_quotation_date' => null,
                'estimated_time_delivery' => null,
                'remark_bp' => null,
                'specifications_bp' => null,
                'item_code' => '',
                'item_name' => '',
                'item_group_code' => '',
                'item_group_name' => '',
                'unit' => '',
                'project_name' => '',
                'current_quantity' => null,
            ];
        }

        $first = $details[0];

        return [
            'estimated_quotation_date' => $first['estimated_quotation_date'] ?? null,
            'estimated_time_delivery' => $first['estimated_time_delivery'] ?? null,
            'remark_bp' => $first['remark_bp'] ?? null,
            'specifications_bp' => $first['specifications_bp'] ?? null,
            'item_code' => $first['item_code'] ?? '',
            'item_name' => $first['item_name'] ?? '',
            'item_group_code' => $first['item_group_code'] ?? '',
            'item_group_name' => $first['item_group_name'] ?? '',
            'unit' => $first['unit'] ?? '',
            'project_name' => $first['project_name'] ?? '',
            'current_quantity' => $first['current_quantity'] ?? null,
        ];
    }

    /**
     * @param  list<string>  $rowIds
     * @return list<array<string, mixed>>
     */
    private function fetchBravoDetailRows(array $rowIds): array
    {
        $rowIds = $this->normalizeRowIds($rowIds);
        if ($rowIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B30BizDoc WITH (NOLOCK)'), 'B30BizDocDetail.BizDocId', '=', 'B30BizDoc.BizDocId')
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
            ->leftJoin(DB::raw('B20Product WITH (NOLOCK)'), 'B30BizDocDetail.ProductId', '=', 'B20Product.Id')
            ->leftJoin(DB::raw('B20Customer WITH (NOLOCK)'), 'B30BizDoc.CustomerId', '=', 'B20Customer.Id')
            ->where('B30BizDocDetail.IsGroup', 0)
            ->where('B30BizDocDetail.IsActive', 1)
            ->where('B30BizDoc.DocCode', '=', self::BRAVO_REQUEST_INQUIRY_DOC_CODE)
            ->where(function ($q) { $q->where('B30BizDoc.PurHH', 1)->orWhere('B30BizDoc.PurTT', 1)->orWhere('B30BizDoc.PurNL', 1); })
            ->where('B30BizDoc.IsActive', '=', 1)
            ->whereRaw(
                'CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')',
                $rowIds
            )
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                B30BizDoc.DocNo                              AS project_code,
                B20ItemGroup.code                            AS item_group_code,
                B20ItemGroup.Name                            AS item_group_name,
                B20Item.code                                 AS item_code,
                B20Item.Name                                 AS item_name,
                B30BizDocDetail.Specifications               AS specifications,
                B30BizDocDetail.Unit                         AS unit,
                B30BizDocDetail.Quantity9                    AS quantity,
                B30BizDocDetail.OriginalAmount9              AS original_amount,
                B30BizDocDetail.EstimatedQuotationDate       AS estimated_quotation_date,
                B30BizDocDetail.EstimatedTimeDelivery        AS estimated_time_delivery,
                B30BizDocDetail.Remark                       AS remark,
                B20Product.Name                              AS project_name,
                B30BizDocDetail.CurrentQuantity               AS current_quantity,
                B30BizDoc.Description                        AS request_description,
                B20Customer.Name                             AS customer_name
            ')
            ->get()
            ->map(static function ($row): array {
                $estimatedDate = $row->estimated_quotation_date;
                if ($estimatedDate instanceof \DateTimeInterface) {
                    $estimatedDate = $estimatedDate->format('Y-m-d');
                } elseif ($estimatedDate !== null) {
                    $estimatedDate = trim((string) $estimatedDate);
                    $estimatedDate = $estimatedDate === '' ? null : $estimatedDate;
                }

                $estimatedDelivery = $row->estimated_time_delivery;
                if ($estimatedDelivery instanceof \DateTimeInterface) {
                    $estimatedDelivery = $estimatedDelivery->format('Y-m-d');
                } elseif ($estimatedDelivery !== null) {
                    $estimatedDelivery = trim((string) $estimatedDelivery);
                    $estimatedDelivery = $estimatedDelivery === '' ? null : $estimatedDelivery;
                }

                return [
                    'row_id' => trim((string) $row->row_id),
                    'project_code' => trim((string) ($row->project_code ?? '')),
                    'item_group_code' => trim((string) ($row->item_group_code ?? '')),
                    'item_group_name' => trim((string) ($row->item_group_name ?? '')),
                    'item_code' => trim((string) ($row->item_code ?? '')),
                    'item_name' => trim((string) ($row->item_name ?? '')),
                    'specifications' => trim((string) ($row->specifications ?? '')),
                    'unit' => trim((string) ($row->unit ?? '')),
                    'quantity' => (float) ($row->quantity ?? 0),
                    'original_amount' => (float) ($row->original_amount ?? 0),
                    'estimated_quotation_date' => $estimatedDate,
                    'estimated_time_delivery' => $estimatedDelivery,
                    'remark' => $row->remark !== null ? trim((string) $row->remark) : null,
                    'project_name' => trim((string) ($row->project_name ?? '')),
                    'current_quantity' => $row->current_quantity !== null ? (float) $row->current_quantity : null,
                    'request_description' => trim((string) ($row->request_description ?? '')),
                    'customer_name' => trim((string) ($row->customer_name ?? '')),
                ];
            })
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $details
     * @param  list<string>  $expectedRowIds
     * @return array<string, mixed>|null
     */
    private function aggregateBravoDetailRows(array $details, array $expectedRowIds): ?array
    {
        if ($details === []) {
            return null;
        }

        $expectedSet = array_fill_keys($this->normalizeRowIds($expectedRowIds), true);
        $matched = array_values(array_filter(
            $details,
            static fn (array $detail): bool => isset($expectedSet[$detail['row_id']])
        ));

        if ($matched === []) {
            return null;
        }

        $first = $matched[0];
        $quantity = 0.0;
        $originalAmount = 0.0;
        foreach ($matched as $detail) {
            $quantity += $detail['quantity'];
            $originalAmount += $detail['original_amount'];
        }

        return [
            'project_code' => $first['project_code'],
            'item_group_code' => $first['item_group_code'],
            'item_group_name' => $first['item_group_name'],
            'item_code' => $first['item_code'],
            'item_name' => $first['item_name'],
            'specifications' => $first['specifications'],
            'unit' => $first['unit'],
            'quantity' => $quantity,
            'original_amount' => $originalAmount,
            'estimated_quotation_date' => $first['estimated_quotation_date'] ?? null,
            'estimated_time_delivery' => $first['estimated_time_delivery'] ?? null,
            'remark' => $first['remark'] ?? null,
            'project_name' => $first['project_name'] ?? '',
            'current_quantity' => $first['current_quantity'] ?? null,
            'request_description' => $first['request_description'] ?? '',
            'customer_name' => $first['customer_name'] ?? '',
        ];
    }

    /**
     * @return list<string>
     */
    private function normalizeRowIds(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map(static function ($v) {
                if ($v === null) {
                    return null;
                }
                $s = trim((string) $v);

                return $s === '' ? null : $s;
            }, $value)));
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $this->normalizeRowIds($decoded);
            }
            $parts = array_map('trim', explode(',', $value));

            return array_values(array_filter($parts, static fn ($v) => $v !== ''));
        }

        if ($value === null) {
            return [];
        }

        $s = trim((string) $value);

        return $s === '' ? [] : [$s];
    }

    public function authUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403, __('api.exceptions.forbidden'));

        return $user;
    }

    public function findRequestById(int $id): ?object
    {
        return $this->quotationRequestRepository->findById($id);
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
        $name = trim((string) ($this->userRepository->resolveDisplayNameById($userId) ?? ''));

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

    public function lineStatusForRequestStatus(string $requestStatus): string
    {
        return match ($requestStatus) {
            QuotationStatus::SLUG_DRAFT => QuotationStatus::SLUG_DRAFT,
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION => QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_COMPLETED => QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED => QuotationStatus::SLUG_CANCELLED,
            default => QuotationStatus::SLUG_DRAFT,
        };
    }

    public function recalculateQuotationStatus(int $quotationId): void
    {
        $this->recalcQuotation($quotationId);
    }

    public function recalculateRfqItemStatus(int $quotationRequestItemId): void
    {
        $this->recalcRequestItem($quotationRequestItemId);
    }

    public function recalculateRfqStatus(int $quotationRequestId): void
    {
        $this->recalcRequest($quotationRequestId);
    }

    public function recalcQuotation(int $quotationId): void
    {
        $quotation = DB::connection('procurement')->table('quotations')
            ->where('quotations.id', $quotationId)
            ->select(['quotations.*'])
            ->first();

        if ($quotation === null) {
            return;
        }

        $status = QuotationStatus::slugOf((int) $quotation->status_id);
        if (in_array($status, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            return;
        }

        $itemStatuses = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->pluck('status_id')
            ->map(static fn ($id) => QuotationStatus::slugOf((int) $id))
            ->all();

        if ($itemStatuses === []) {
            $this->quotationRepository->updateQuotationStatusById(
                $quotationId,
                QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
            );

            return;
        }

        $activeStatuses = array_values(array_filter(
            $itemStatuses,
            static fn ($s) => $s !== QuotationStatus::SLUG_CANCELLED
        ));

        if ($activeStatuses === []) {
            $this->quotationRepository->updateQuotationStatusById(
                $quotationId,
                QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
            );

            return;
        }

        $hasAwaiting = $this->hasAny($activeStatuses, [QuotationStatus::SLUG_PENDING_RESPONSE, QuotationStatus::SLUG_RETURNED]);
        $hasDraft = in_array(QuotationStatus::SLUG_DRAFT, $activeStatuses, true);
        $allSupplierDone = ! $hasAwaiting && ! $hasDraft
            && $this->allIn($activeStatuses, array_merge(
                [QuotationStatus::SLUG_RESPONDED, QuotationStatus::SLUG_NO_QUOTE, QuotationStatus::SLUG_CANCELLED],
                [QuotationStatus::SLUG_COMPLETED]
            ));

        $next = $status;
        if ($hasAwaiting || $hasDraft) {
            $next = in_array(QuotationStatus::SLUG_RETURNED, $activeStatuses, true)
                ? QuotationStatus::SLUG_RETURNED
                : QuotationStatus::SLUG_PENDING_RESPONSE;
        } elseif ($allSupplierDone) {
            $next = QuotationStatus::SLUG_RESPONDED;
        }

        if ($next === $status) {
            return;
        }

        $this->quotationRepository->updateQuotationStatusById(
            $quotationId,
            QuotationStatus::idOf($next),
        );
    }

    public function recalcRequestItem(int $requestItemId): void
    {
        $line = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_items.id', $requestItemId)
            ->select(['quotation_request_items.*'])
            ->first();

        if ($line === null) {
            return;
        }

        $lineStatus = QuotationStatus::slugOf((int) $line->status_id);
        if (in_array($lineStatus, [
            QuotationStatus::SLUG_CANCELLED,
            QuotationStatus::SLUG_COMPLETED,
        ], true)) {
            return;
        }

        $request = DB::connection('procurement')->table('quotation_requests')
            ->where('quotation_requests.id', (int) $line->quotation_request_id)
            ->select(['quotation_requests.status_id'])
            ->first();

        if ($request === null) {
            return;
        }

        $requestStatus = QuotationStatus::slugOf((int) $request->status_id);
        if (in_array($requestStatus, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            return;
        }

        $itemStatuses = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_request_item_id', $requestItemId)
            ->pluck('status_id')
            ->map(static fn ($id) => QuotationStatus::slugOf((int) $id))
            ->all();

        if ($itemStatuses === []) {
            return;
        }

        $next = $this->resolveRequestLineStatus($itemStatuses);

        if ($next !== $lineStatus) {
            DB::connection('procurement')->table('quotation_request_items')->where('id', $requestItemId)->update([
                'status_id' => QuotationStatus::idOf($next),
                'updated_at' => now(),
            ]);
        }
    }

    public function recalcRequest(int $requestId): void
    {
        $request = DB::connection('procurement')->table('quotation_requests')
            ->where('quotation_requests.id', $requestId)
            ->select(['quotation_requests.status_id'])
            ->first();

        if ($request === null) {
            return;
        }

        $status = QuotationStatus::slugOf((int) $request->status_id);
        if (in_array($status, [
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            return;
        }

        $lineStatuses = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->pluck('status_id')
            ->map(static fn ($id) => QuotationStatus::slugOf((int) $id))
            ->all();

        if ($lineStatuses === []) {
            return;
        }

        if ($this->allIn($lineStatuses, [QuotationStatus::SLUG_CANCELLED])) {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                'updated_at' => now(),
            ]);

            return;
        }

        $activeLines = array_values(array_filter(
            $lineStatuses,
            static fn ($s) => $s !== QuotationStatus::SLUG_CANCELLED
        ));

        $next = QuotationStatus::SLUG_PENDING_EVALUATION;
        if ($this->hasAny($activeLines, [
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ])) {
            $next = QuotationStatus::SLUG_PENDING_RESPONSE;
        }

        if ($next !== $status) {
            DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->update([
                'status_id' => QuotationStatus::idOf($next),
                'updated_at' => now(),
            ]);
        }
    }

    public function recalcRequestTree(int $requestId): void
    {
        $this->applyRfqExpiryIfDue($requestId);

        $quotationIds = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($quotationIds as $quotationId) {
            $this->recalcQuotation($quotationId);
        }

        $itemIds = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($itemIds as $itemId) {
            $this->recalcRequestItem($itemId);
        }

        $this->recalcRequest($requestId);

        $this->maybeMarkNoResponseExpiredRequest($requestId);
        $this->maybeAutoCompleteExpiredRequest($requestId);
    }

    /**
     * Public wrapper — respond path applies expiry before accepting lines.
     */
    public function applyRfqExpiryIfDuePublic(int $requestId): void
    {
        $this->applyRfqExpiryIfDue($requestId);
    }

    /**
     * Hủy dòng/báo giá còn chờ phản hồi khi RFQ đã quá expired_date.
     */
    private function applyRfqExpiryIfDue(int $requestId): void
    {
        $request = DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->first();
        if ($request === null) {
            return;
        }

        $status = QuotationStatus::slugOf((int) $request->status_id);
        if (in_array($status, [
            QuotationStatus::SLUG_DRAFT,
            QuotationStatus::SLUG_COMPLETED,
            QuotationStatus::SLUG_CANCELLED,
        ], true)) {
            return;
        }

        $rfqExpired = trim((string) ($request->expired_date ?? ''));
        if ($rfqExpired === '' || ! QuoteManagementRule::isResponseDeadlinePassed($rfqExpired)) {
            return;
        }

        $reason = (string) __('api.quotation_request.auto_expired_cancel_reason');
        $now = now();
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $awaitingItemStatusIds = QuotationStatus::idsOf(QuoteManagementRule::PENDING_ITEM_STATUSES_FOR_EXPIRY_CANCEL);

        // Chỉ hủy dòng quotation còn pending; giữ nguyên dòng đã phản hồi.
        DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')->from('quotations')->where('quotation_request_id', $requestId);
            })
            ->whereIn('status_id', $awaitingItemStatusIds)
            ->update([
                'status_id' => $cancelledId,
                'updated_at' => $now,
            ]);

        // RFQ item: không bulk-cancel (có thể vẫn còn supplier đã respond trên cùng dòng).
        // Gắn cancel_reason cho RFQ item không còn active quotation item nào.
        $rfqItemIds = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_PENDING_RESPONSE,
                QuotationStatus::SLUG_RETURNED,
            ]))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($rfqItemIds as $rfqItemId) {
            $hasActiveQuoteLine = DB::connection('procurement')->table('quotation_items')
                ->where('quotation_request_item_id', $rfqItemId)
                ->where('status_id', '!=', $cancelledId)
                ->exists();

            if (! $hasActiveQuoteLine) {
                DB::connection('procurement')->table('quotation_request_items')->where('id', $rfqItemId)->update([
                'status_id' => $cancelledId,
                'cancel_reason' => $reason,
                'updated_at' => $now,
            ]);
            }
        }

        $blockingQuotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
            QuotationStatus::SLUG_DRAFT,
        ]);

        $quotationIds = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->whereIn('status_id', $blockingQuotationStatusIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($quotationIds as $quotationId) {
            $this->quotationRepository->cancelQuotationIfNoActiveItems($quotationId);
        }
    }

    private function maybeAutoCompleteExpiredRequest(int $requestId): void
    {
        // Review-mandatory: PE + valid responded stays PE until Quotation Review is approved.
        // Expiry must not auto-complete the RFQ.
        unset($requestId);
    }

    public function processExpiredQuotationRequests(): int
    {
        $statusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ]);
        $blockingQuotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);
        $pendingEvaluationId = QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_EVALUATION);
        $completedId = QuotationStatus::idOf(QuotationStatus::SLUG_COMPLETED);

        $requestIds = DB::connection('procurement')->table('quotation_requests')
            ->whereNotNull('expired_date')
            ->whereDate('expired_date', '<', Carbon::today())
            ->whereIn('status_id', $statusIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        foreach ($requestIds as $requestId) {
            $blockingQuotationIds = DB::connection('procurement')->table('quotations')
                ->where('quotation_request_id', $requestId)
                ->whereIn('status_id', $blockingQuotationStatusIds)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();
            $beforeStatusId = (int) DB::connection('procurement')->table('quotation_requests')
                ->where('id', $requestId)
                ->value('status_id');
            $wasPendingEvaluation = $beforeStatusId === $pendingEvaluationId;

            DB::connection('procurement')->transaction(function () use ($requestId): void {
                // Serialize with NCC respond / buyer extend on the same RFQ.
                DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->lockForUpdate()->first();
                $this->recalcRequestTree($requestId);
            });

            $cancelledQuotationIds = [];
            if ($blockingQuotationIds !== []) {
                $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
                $cancelledQuotationIds = DB::connection('procurement')->table('quotations')
                    ->whereIn('id', $blockingQuotationIds)
                    ->where('status_id', $cancelledId)
                    ->pluck('id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
            }

            $afterStatusId = (int) DB::connection('procurement')->table('quotation_requests')
                ->where('id', $requestId)
                ->value('status_id');
            $autoCompleted = $wasPendingEvaluation && $afterStatusId === $completedId;

            $this->deadlineMailService->notifyAfterRfqExpiryProcessed(
                $requestId,
                $cancelledQuotationIds,
                $autoCompleted,
            );
        }

        return count($requestIds);
    }

    /**
     * @param  list<string>  $statuses
     */
    private function resolveRequestLineStatus(array $statuses): string
    {
        $active = array_values(array_filter(
            $statuses,
            static fn ($s) => $s !== QuotationStatus::SLUG_CANCELLED
        ));

        if ($active === []) {
            return QuotationStatus::SLUG_CANCELLED;
        }

        if ($this->hasAny($active, [QuotationStatus::SLUG_PENDING_RESPONSE, QuotationStatus::SLUG_RETURNED])
            || in_array(QuotationStatus::SLUG_DRAFT, $active, true)) {
            return QuotationStatus::SLUG_PENDING_RESPONSE;
        }

        return QuotationStatus::SLUG_PENDING_EVALUATION;
    }

    /**
     * @param  list<string>  $haystack
     * @param  list<string>  $needles
     */
    private function hasAny(array $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (in_array($needle, $haystack, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $haystack
     * @param  list<string>  $allowed
     */
    private function allIn(array $haystack, array $allowed): bool
    {
        foreach ($haystack as $value) {
            if (! in_array($value, $allowed, true)) {
                return false;
            }
        }

        return $haystack !== [];
    }

    public function viewsAll(User $user): bool
    {
        return $this->accessService->viewsAll($user);
    }

    public function applyRequestScope(Builder $query, User $user, string $tableAlias = 'quotation_requests'): void
    {
        $this->accessService->applyRfqScope($query, $user, $tableAlias);
    }

    public function assertCanAccessRequest(User $user, object $request): void
    {
        $this->accessService->assertCanAccessRfq($user, $request);
    }

    public function assertEmployeeCanAccessRequest(User $user, object $request): void
    {
        $this->accessService->assertCanAccessRfq($user, $request);
    }

    public function assertCanAccessRequestId(User $user, int $requestId): void
    {
        $this->accessService->assertCanAccessRfqId($user, $requestId);
    }

    public function assertCanAccessQuotationId(User $user, int $quotationId): void
    {
        $this->accessService->assertCanAccessQuotationId($user, $quotationId);
    }

    public function assertCanAccessRequestItemId(User $user, int $itemId): void
    {
        $this->accessService->assertCanAccessRequestItemId($user, $itemId);
    }

    /**
     * Buyer manual complete is never exposed: Review approve or RFQ cancel only.
     *
     * @param  list<int>  $requestIds
     * @return list<int>
     */
    private function filterRequestIdsReadyToComplete(array $requestIds): array
    {
        return [];
    }

    private function requestHasValidRespondedItems(int $requestId): bool
    {
        return DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')->from('quotations')->where('quotation_request_id', $requestId);
            })
            ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_RESPONDED))
            ->exists();
    }

    private function requestHasApprovedReview(int $requestId): bool
    {
        return DB::connection('procurement')->table('quotation_reviews')
            ->where('quotation_request_id', $requestId)
            ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_APPROVED))
            ->exists();
    }
}
