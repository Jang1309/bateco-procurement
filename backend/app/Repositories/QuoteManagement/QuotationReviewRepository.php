<?php

namespace App\Repositories\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Services\QuoteManagement\QuotationRequestService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class QuotationReviewRepository
{
    private const BRAVO_CONNECTION = 'bravo';

    /** @var list<string> */
    public const ACTIVE_REVIEW_STATUS_SLUGS = [
        QuotationStatus::SLUG_DRAFT,
        QuotationStatus::SLUG_EVALUATING,
        QuotationStatus::SLUG_PENDING_EVALUATION,
        QuotationStatus::SLUG_PENDING_APPROVAL,
        QuotationStatus::SLUG_REJECTED,
    ];

    /**
     * @var array<string, array{sql: string, searchable: bool}>
     */
    private const LIST_COLUMNS = [
        'id' => ['sql' => 'quotation_reviews.id', 'searchable' => false],
        'code' => ['sql' => 'quotation_reviews.code', 'searchable' => true],
        'quotation_request_code' => ['sql' => 'qr.code', 'searchable' => true],
        'person_in_charge_username' => ['sql' => 'pic.username', 'searchable' => true],
        'status' => ['sql' => 'qs.name_vi', 'searchable' => true],
        'status_label' => ['sql' => 'qs.name_vi', 'searchable' => true],
        'created_at' => ['sql' => 'quotation_reviews.created_at', 'searchable' => true],
        'updated_at' => ['sql' => 'quotation_reviews.updated_at', 'searchable' => true],
    ];

    public function listColumnKeys(): array
    {
        return array_keys(self::LIST_COLUMNS);
    }

    public function listBaseQuery(): Builder
    {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qs');

        return DB::connection('procurement')->table('quotation_reviews')
            ->join('quotation_statuses as qs', 'qs.id', '=', 'quotation_reviews.status_id')
            ->join('quotation_requests as qr', 'qr.id', '=', 'quotation_reviews.quotation_request_id')
            ->select([
                'quotation_reviews.id',
                'quotation_reviews.code',
                'quotation_reviews.quotation_request_id',
                'quotation_reviews.biz_doc_id_qc',
                'quotation_reviews.created_by_user_id',
                'quotation_reviews.created_at',
                'quotation_reviews.updated_at',
            ])
            ->selectRaw('qr.code AS quotation_request_code')
            ->selectRaw('qr.person_in_charge_user_id')
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect);
    }

    /**
     * @param  array<int, string>  $allowedKeys
     */
    public function applyListFilters(Builder $query, array $filters, array $allowedKeys): void
    {
        foreach ($filters as $col => $model) {
            if (
                ! is_string($col)
                || ! preg_match('/^[A-Za-z0-9_]+$/', $col)
                || ! in_array($col, $allowedKeys, true)
                || ! is_array($model)
            ) {
                continue;
            }

            $sqlCol = $this->sqlFor($col);
            if ($sqlCol === null) {
                continue;
            }

            if ($col === 'person_in_charge_username') {
                $this->applyPersonInChargeFilter($query, $model);

                continue;
            }

            if (isset($model['filterType'], $model['type'], $model['filter']) && $model['filterType'] === 'text') {
                $filter = trim((string) $model['filter']);
                if ($filter === '') {
                    continue;
                }
                $type = (string) $model['type'];
                if ($type === 'equals') {
                    $query->where($sqlCol, '=', $filter);
                } elseif ($type === 'contains') {
                    $query->where($sqlCol, 'like', '%'.$filter.'%');
                }
            }
        }
    }

    public function applyListGlobalSearch(Builder $query, ?string $search, int $minLen = 2): void
    {
        if ($search === null || mb_strlen($search) < $minLen) {
            return;
        }

        $kw = '%'.$search.'%';
        $picIds = User::idsByUsername('contains', $search);
        $query->where(function ($q) use ($kw, $picIds): void {
            $q->where('quotation_reviews.code', 'like', $kw)
                ->orWhere('qr.code', 'like', $kw);
            if ($picIds !== []) {
                $q->orWhereIn('qr.person_in_charge_user_id', $picIds);
            }
        });
    }

    public function applyListSort(Builder $query, ?string $sort, string $order): void
    {
        $allowed = array_keys(self::LIST_COLUMNS);
        if ($sort === null || ! in_array($sort, $allowed, true)) {
            $query->orderByRaw(QuotationStatus::workflowOrderSql('quotation_reviews.status_id'))->orderByDesc('quotation_reviews.created_at');

            return;
        }

        if ($sort === 'person_in_charge_username') {
            $this->orderByPersonInCharge($query, $order === 'asc' ? 'asc' : 'desc');

            return;
        }

        $sql = $this->sqlFor($sort);
        if ($sql === null) {
            $query->orderByRaw(QuotationStatus::workflowOrderSql('quotation_reviews.status_id'))->orderByDesc('quotation_reviews.created_at');

            return;
        }

        $query->orderBy($sql, $order === 'asc' ? 'asc' : 'desc');
    }

    private function sqlFor(string $key): ?string
    {
        if ($key === 'status' || $key === 'status_label') {
            return QuotationStatus::localizedLabelSqlExpr('qs');
        }

        return self::LIST_COLUMNS[$key]['sql'] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchListPage(Builder $query, int $offset, int $limit): array
    {
        $rows = (clone $query)
            ->offset($offset)
            ->limit($limit)
            ->get();

        return $this->withPersonInCharge(array_map(static fn ($row) => (array) $row, $rows->all()));
    }

    public function findHeaderById(int $id): ?object
    {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qs');

        $row = DB::connection('procurement')->table('quotation_reviews')
            ->join('quotation_statuses as qs', 'qs.id', '=', 'quotation_reviews.status_id')
            ->join('quotation_requests as qr', 'qr.id', '=', 'quotation_reviews.quotation_request_id')
            ->where('quotation_reviews.id', $id)
            ->select(['quotation_reviews.*'])
            ->selectRaw('qr.code AS quotation_request_code')
            ->selectRaw('qr.request_date AS quotation_request_date')
            ->selectRaw('qr.expired_date AS quotation_request_expired_date')
            ->selectRaw('qr.created_by_user_id AS quotation_request_created_by_user_id')
            ->selectRaw('qr.person_in_charge_user_id')
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->first();

        if ($row === null) {
            return null;
        }

        $names = User::usernamesByIds([
            (int) $row->created_by_user_id,
            (int) $row->person_in_charge_user_id,
            (int) $row->quotation_request_created_by_user_id,
        ]);
        $row->person_in_charge_username = $names[(int) $row->person_in_charge_user_id] ?? null;
        $row->created_by_username = $names[(int) $row->created_by_user_id] ?? null;
        $row->quotation_request_created_by_username = $names[(int) $row->quotation_request_created_by_user_id] ?? null;

        return $row;
    }

    public function findRequestById(int $requestId): ?object
    {
        return DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->first();
    }

    /**
     * @return list<object>
     */
    public function fetchEligibleRequestItems(int $quotationRequestId): array
    {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);

        return DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $quotationRequestId)
            ->where('status_id', '!=', $cancelledId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Candidate hợp lệ cho Quotation Review: dòng quotation_item đã responded (có giá).
     * Không lấy no_quote / cancelled. Hỗ trợ cả completed (legacy sau khi RFQ đã complete).
     *
     * @return list<object>
     */
    public function fetchRespondedQuotationItemsForRequestItem(int $requestItemId): array
    {
        $itemStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_RESPONDED,
            QuotationStatus::SLUG_COMPLETED,
        ]);
        $quotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_RESPONDED,
            QuotationStatus::SLUG_PENDING_EVALUATION,
            QuotationStatus::SLUG_COMPLETED,
        ]);

        return DB::connection('procurement')->table('quotation_items as qi')
            ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
            ->where('qi.quotation_request_item_id', $requestItemId)
            ->whereIn('qi.status_id', $itemStatusIds)
            ->whereIn('q.status_id', $quotationStatusIds)
            ->select([
                'qi.id as quotation_item_id',
                'qi.quotation_id',
                'qi.quotation_request_item_id',
                'qi.row_id_qr',
                'q.biz_doc_id_qr',
            ])
            ->get()
            ->map(function ($row) {
                $quoteFields = app(QuotationRequestService::class)->appendSupplierQuoteFieldsFromBravo([
                    (array) $row,
                ])[0] ?? [];
                if ((float) ($quoteFields['total_amount'] ?? 0) <= 0) {
                    return null;
                }

                $row->company_code = app(QuotationRepository::class)->companyCodeForBizDocId((string) ($row->biz_doc_id_qr ?? ''));

                return $row;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<object>
     */
    public function lookupSupplierNames(array $companyCodes): array
    {
        $companyCodes = array_values(array_unique(array_filter(array_map(
            static fn ($c) => trim((string) $c),
            $companyCodes
        ), static fn ($c) => $c !== '')));

        if ($companyCodes === []) {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.IsGroup', 0)
            ->where('B20Customer.IsActive', 1)
            ->whereIn('B20Customer.Code', array_map('strval', $companyCodes))
            ->selectRaw('RTRIM(B20Customer.Code) AS company_code, B20Customer.Name AS company_name')
            ->get()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function lookupSupplierCodesByNameLike(string $keyword, int $limit = 200): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.IsGroup', 0)
            ->where('B20Customer.IsActive', 1)
            ->where('B20Customer.Name', 'like', '%'.$keyword.'%')
            ->limit(max(1, min(500, $limit)))
            ->selectRaw('RTRIM(B20Customer.Code) AS company_code')
            ->pluck('company_code')
            ->map(static fn ($c) => trim((string) $c))
            ->filter(static fn ($c) => $c !== '')
            ->values()
            ->all();
    }

    public function activeReviewExistsForRequest(int $quotationRequestId): bool
    {
        return $this->findActiveReviewByRequestId($quotationRequestId) !== null;
    }

    public function findActiveReviewByRequestId(int $quotationRequestId): ?object
    {
        $statusIds = QuotationStatus::idsOf(self::ACTIVE_REVIEW_STATUS_SLUGS);

        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qs');

        return DB::connection('procurement')->table('quotation_reviews as qrv')
            ->join('quotation_statuses as qs', 'qs.id', '=', 'qrv.status_id')
            ->where('qrv.quotation_request_id', $quotationRequestId)
            ->whereIn('qrv.status_id', $statusIds)
            ->select(['qrv.id', 'qrv.code'])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->orderByDesc('qrv.id')
            ->first();
    }

    /**
     * @return list<object>
     */
    public function fetchAppliedCriteriaForReview(int $reviewId): array
    {
        return DB::connection('procurement')->table('quotation_review_applied_criteria')
            ->where('quotation_review_id', $reviewId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<object>
     */
    public function fetchReviewItems(int $reviewId): array
    {
        return DB::connection('procurement')->table('quotation_review_items')
            ->where('quotation_review_id', $reviewId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function findReviewItemById(int $reviewItemId): ?object
    {
        return DB::connection('procurement')->table('quotation_review_items')
            ->where('id', $reviewItemId)
            ->first();
    }

    /**
     * @return list<object>
     */
    public function fetchCandidatesForReviewItem(int $reviewItemId): array
    {
        return DB::connection('procurement')->table('quotation_review_candidates')
            ->where('quotation_review_item_id', $reviewItemId)
            ->orderBy('rank')
            ->orderByDesc('score')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<object>
     */
    public function fetchComparisonsForReviewItem(int $reviewItemId): array
    {
        return DB::connection('procurement')->table('quotation_review_comparisons')
            ->where('quotation_review_item_id', $reviewItemId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * RFQ đủ điều kiện tạo Review: pending_evaluation + có ≥1 dòng responded hợp lệ + không có review active.
     *
     * @return list<array<string, mixed>>
     */
    public function listEligibleRfqs(Builder $scopedQuery, int $offset, int $limit): array
    {
        $pendingEvaluationId = QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_EVALUATION);
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $respondedItemId = QuotationStatus::idOf(QuotationStatus::SLUG_RESPONDED);
        $activeStatusIds = QuotationStatus::idsOf(self::ACTIVE_REVIEW_STATUS_SLUGS);

        $rows = (clone $scopedQuery)
            ->where('quotation_requests.status_id', $pendingEvaluationId)
            ->whereNotExists(function ($q) use ($activeStatusIds): void {
                $q->select(DB::raw(1))
                    ->from('quotation_reviews as qrv')
                    ->whereColumn('qrv.quotation_request_id', 'quotation_requests.id')
                    ->whereIn('qrv.status_id', $activeStatusIds);
            })
            ->whereExists(function ($q) use ($cancelledId, $respondedItemId): void {
                $q->select(DB::raw(1))
                    ->from('quotation_request_items as qri')
                    ->join('quotation_items as qi', 'qi.quotation_request_item_id', '=', 'qri.id')
                    ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
                    ->whereColumn('qri.quotation_request_id', 'quotation_requests.id')
                    ->where('qri.status_id', '!=', $cancelledId)
                    ->where('qi.status_id', $respondedItemId);
            })
            ->orderByDesc('quotation_requests.id')
            ->offset($offset)
            ->limit($limit)
            ->get(['quotation_requests.id', 'quotation_requests.code', 'quotation_requests.person_in_charge_user_id']);

        return array_map(static fn ($row) => (array) $row, $rows->all());
    }

    public function countEligibleRfqs(Builder $scopedQuery): int
    {
        $pendingEvaluationId = QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_EVALUATION);
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $respondedItemId = QuotationStatus::idOf(QuotationStatus::SLUG_RESPONDED);
        $activeStatusIds = QuotationStatus::idsOf(self::ACTIVE_REVIEW_STATUS_SLUGS);

        return (int) (clone $scopedQuery)
            ->where('quotation_requests.status_id', $pendingEvaluationId)
            ->whereNotExists(function ($q) use ($activeStatusIds): void {
                $q->select(DB::raw(1))
                    ->from('quotation_reviews as qrv')
                    ->whereColumn('qrv.quotation_request_id', 'quotation_requests.id')
                    ->whereIn('qrv.status_id', $activeStatusIds);
            })
            ->whereExists(function ($q) use ($cancelledId, $respondedItemId): void {
                $q->select(DB::raw(1))
                    ->from('quotation_request_items as qri')
                    ->join('quotation_items as qi', 'qi.quotation_request_item_id', '=', 'qri.id')
                    ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
                    ->whereColumn('qri.quotation_request_id', 'quotation_requests.id')
                    ->where('qri.status_id', '!=', $cancelledId)
                    ->where('qi.status_id', $respondedItemId);
            })
            ->count();
    }

    public function lockReviewForUpdate(int $reviewId): ?object
    {
        return DB::connection('procurement')->table('quotation_reviews')->where('id', $reviewId)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyPersonInChargeFilter(Builder $query, array $model): void
    {
        if (! isset($model['filterType'], $model['type'], $model['filter']) || $model['filterType'] !== 'text') {
            return;
        }

        $filter = trim((string) $model['filter']);
        if ($filter === '') {
            return;
        }

        $type = (string) $model['type'];
        if (! in_array($type, ['equals', 'contains'], true)) {
            return;
        }

        $ids = User::idsByUsername($type, $filter);
        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('qr.person_in_charge_user_id', $ids);
    }

    private function orderByPersonInCharge(Builder $query, string $direction): void
    {
        $ids = \App\Models\User::orderedIds($direction);
        if ($ids === []) {
            $query->orderBy('qr.person_in_charge_user_id');

            return;
        }

        $cases = [];
        foreach ($ids as $index => $id) {
            $cases[] = 'WHEN '.$id.' THEN '.$index;
        }
        $else = $direction === 'asc' ? -1 : count($ids);
        $query->orderByRaw('CASE qr.person_in_charge_user_id '.implode(' ', $cases).' ELSE '.$else.' END');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withPersonInCharge(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) ($row['person_in_charge_user_id'] ?? 0);
        }
        $names = User::usernamesByIds($ids);
        foreach ($rows as &$row) {
            $row['person_in_charge_username'] = $names[(int) ($row['person_in_charge_user_id'] ?? 0)] ?? null;
        }

        return $rows;
    }
}
