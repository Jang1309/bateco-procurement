<?php

namespace App\Repositories\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class QuotationRequestRepository
{
    /**
     * @var array<string, array{sql: string, searchable: bool}>
     */
    private const LIST_COLUMNS = [
        'id' => ['sql' => 'quotation_requests.id',                        'searchable' => false],
        'code' => ['sql' => 'quotation_requests.code',                       'searchable' => true],
        'quotation_request_code' => ['sql' => 'quotation_requests.code',                       'searchable' => true],
        'request_date' => ['sql' => 'quotation_requests.request_date',               'searchable' => true],
        'expired_date' => ['sql' => 'quotation_requests.expired_date',               'searchable' => true],
        'cancel_reason' => ['sql' => 'quotation_requests.cancel_reason',              'searchable' => true],
        'created_by_user_id' => ['sql' => 'quotation_requests.created_by_user_id',         'searchable' => false],
        'person_in_charge_user_id' => ['sql' => 'quotation_requests.person_in_charge_user_id',  'searchable' => false],
        'created_by_username' => ['sql' => 'cu.username',                                   'searchable' => true],
        'person_in_charge_username' => ['sql' => 'pic.username',                                  'searchable' => true],
        'status' => ['sql' => 'qrs.name_vi',                                      'searchable' => true],
        'status_label' => ['sql' => 'qrs.name_vi',                                      'searchable' => true],
        'created_at' => ['sql' => 'quotation_requests.created_at',                 'searchable' => true],
        'updated_at' => ['sql' => 'quotation_requests.updated_at',                 'searchable' => true],
    ];

    private const MAX_SEARCH_COLS = 4;

    /** @var array<string, string> */
    private const USERNAME_ID_SQL = [
        'cu.username' => 'quotation_requests.created_by_user_id',
        'pic.username' => 'quotation_requests.person_in_charge_user_id',
    ];

    public function listColumnKeys(): array
    {
        return array_keys(self::LIST_COLUMNS);
    }

    public function listBaseQuery(): Builder
    {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qrs');

        return DB::connection('procurement')->table('quotation_requests')
            ->join('quotation_statuses as qrs', 'qrs.id', '=', 'quotation_requests.status_id')
            ->select([
                'quotation_requests.created_by_user_id',
                'quotation_requests.person_in_charge_user_id',
                'quotation_requests.id',
                'quotation_requests.code AS quotation_request_code',
                'quotation_requests.request_date',
                'quotation_requests.expired_date',
                'quotation_requests.cancel_reason',
                'quotation_requests.created_at',
                'quotation_requests.updated_at',
            ])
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

            if (
                isset($model['operator'], $model['conditions'])
                && is_string($model['operator'])
                && is_array($model['conditions'])
                && $model['conditions'] !== []
            ) {
                $join = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $conditions = array_values(array_filter($model['conditions'], 'is_array'));
                $query->where(function ($q) use ($sqlCol, $conditions, $join): void {
                    foreach ($conditions as $i => $condition) {
                        $this->applyCondition($q, $sqlCol, $condition, $i === 0 ? 'where' : $join);
                    }
                });

                continue;
            }

            if (
                isset($model['operator'], $model['condition1'], $model['condition2'])
                && is_string($model['operator'])
            ) {
                $join = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $c1 = is_array($model['condition1']) ? $model['condition1'] : null;
                $c2 = is_array($model['condition2']) ? $model['condition2'] : null;
                $query->where(function ($q) use ($sqlCol, $c1, $c2, $join): void {
                    if ($c1) {
                        $this->applyCondition($q, $sqlCol, $c1, 'where');
                    }
                    if ($c2) {
                        $this->applyCondition($q, $sqlCol, $c2, $join);
                    }
                });

                continue;
            }

            $this->applyCondition($query, $sqlCol, $model, 'where');
        }
    }

    public function applyListGlobalSearch(Builder $query, ?string $search, int $minLen): void
    {
        if ($search === null || mb_strlen($search) < $minLen) {
            return;
        }

        $searchCols = array_slice(
            array_unique(array_values(array_filter(
                array_map(fn ($k) => $this->searchableColFor($k), $this->listColumnKeys())
            ))),
            0,
            self::MAX_SEARCH_COLS
        );

        if ($searchCols === []) {
            return;
        }

        $query->where(function ($q) use ($searchCols, $search): void {
            foreach ($searchCols as $col) {
                $q->orWhere($col, 'LIKE', '%'.$search.'%');
            }
        });
    }

    public function applyListSort(Builder $query, ?string $sort, string $order): void
    {
        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';

        if ($sort !== null && preg_match('/^[A-Za-z0-9_]+$/', $sort)) {
            $sql = $this->sqlFor($sort);
            if ($sql !== null) {
                $this->orderByColumn($query, $sql, $validOrder);

                return;
            }
        }

        $query->orderByDesc('quotation_requests.id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchListPage(Builder $query, int $offset, int $limit): array
    {
        return $this->withUsernames(
            $query->offset($offset)->limit($limit)->get()->map(fn ($r) => (array) $r)->all()
        );
    }

    /**
     * @return array{request: array<string, mixed>, items: list<array<string, mixed>>}|null
     */
    public function findForEdit(int $id): ?array
    {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qrs');

        $row = DB::connection('procurement')->table('quotation_requests as qr')
            ->join('quotation_statuses as qrs', 'qrs.id', '=', 'qr.status_id')
            ->where('qr.id', $id)
            ->select([
                'qr.id',
                'qr.code',
                'qr.request_date',
                'qr.expired_date',
                'qr.cancel_reason',
                'qr.status_id',
                'qr.created_by_user_id',
                'qr.person_in_charge_user_id',
                'qr.created_at',
                'qr.updated_at',
            ])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->first();

        if ($row === null) {
            return null;
        }

        [$itemStatusSelect, $itemStatusLabelSelect] = QuotationStatus::selectSqlFragments('qris');

        $items = DB::connection('procurement')->table('quotation_request_items as qri')
            ->join('quotation_statuses as qris', 'qris.id', '=', 'qri.status_id')
            ->where('qri.quotation_request_id', $id)
            ->orderBy('qri.id')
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
            ->get()
            ->map(static fn ($item) => (array) $item)
            ->all();

        $request = $this->withUsernames([(array) $row])[0];

        return [
            'request' => $request,
            'items' => $items,
        ];
    }

    public function findById(int $id): ?object
    {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('qrs');

        return DB::connection('procurement')->table('quotation_requests as qr')
            ->join('quotation_statuses as qrs', 'qrs.id', '=', 'qr.status_id')
            ->where('qr.id', $id)
            ->select(['qr.*'])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAsArray(int $id): ?array
    {
        $row = $this->findById($id);

        return $row === null ? null : (array) $row;
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $statuses
     * @return array<int, int>
     */
    public function findIdsByStatuses(array $ids, array $statuses): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::connection('procurement')->table('quotation_requests')
            ->whereIn('id', $ids)
            ->whereIn('status_id', QuotationStatus::idsOf($statuses))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<array<string, mixed>>
     */
    public function findManyWithRelationsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $requests = DB::connection('procurement')->table('quotation_requests')->whereIn('id', $ids)->orderBy('id')->get();
        $itemsByRequest = DB::connection('procurement')->table('quotation_request_items')
            ->whereIn('quotation_request_id', $ids)
            ->orderBy('id')
            ->get()
            ->groupBy('quotation_request_id');

        return $requests->map(function ($request) use ($itemsByRequest) {
            $data = (array) $request;
            $data['status'] = QuotationStatus::slugOf((int) $request->status_id);
            $data['items'] = ($itemsByRequest[$request->id] ?? collect())
                ->map(static function ($item) {
                    $row = (array) $item;
                    $row['status'] = QuotationStatus::slugOf((int) $item->status_id);

                    return $row;
                })
                ->values()
                ->all();

            return $data;
        })->all();
    }

    /**
     * @param  array<int, int>  $ids
     */
    public function bulkUpdateStatus(array $ids, string $status): int
    {
        if ($ids === []) {
            return 0;
        }

        return DB::connection('procurement')->table('quotation_requests')
            ->whereIn('id', $ids)
            ->update([
                'status_id' => QuotationStatus::idOf($status),
                'updated_at' => now(),
            ]);
    }

    public function promoteToPendingEvaluationFromPendingResponse(int $id): int
    {
        return DB::connection('procurement')->table('quotation_requests')
            ->where('id', $id)
            ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_RESPONSE))
            ->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_EVALUATION),
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $updates
     */
    public function updateById(int $id, array $updates): int
    {
        if ($updates === []) {
            return 0;
        }

        $updates['updated_at'] = now();

        return DB::connection('procurement')->table('quotation_requests')->where('id', $id)->update($updates);
    }

    /**
     * @param  array<int, int>  $ids
     */
    public function bulkSendRequests(array $ids, string $requestDate, string $expiredDate): int
    {
        if ($ids === []) {
            return 0;
        }

        $now = now();

        return DB::connection('procurement')->table('quotation_requests')
            ->whereIn('id', $ids)
            ->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_RESPONSE),
                'request_date' => $requestDate,
                'expired_date' => $expiredDate,
                'updated_at' => $now,
            ]);
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function bulkUpdateItemStatusByRequestIds(array $requestIds, string $status): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_request_items')
            ->whereIn('quotation_request_id', $requestIds)
            ->where('status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED))
            ->update([
                'status_id' => QuotationStatus::idOf($status),
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function bulkCancelItemsByRequestIds(array $requestIds): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_request_items')
            ->whereIn('quotation_request_id', $requestIds)
            ->update([
                'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                'updated_at' => now(),
            ]);
    }

    /**
     * @return list<int> quotation_request_item ids missing any quotation_item
     */
    public function findItemIdsWithoutQuotationItems(int $requestId): array
    {
        $allItemIds = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->where('status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($allItemIds === []) {
            return [];
        }

        $covered = DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_request_item_id', $allItemIds)
            ->distinct()
            ->pluck('quotation_request_item_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        return array_values(array_diff($allItemIds, $covered));
    }

    /**
     * RFQ sẵn sàng gửi: có ≥1 dòng active, mọi dòng active đã gán NCC, và có ≥1 quotation nháp.
     *
     * @param  list<int>  $requestIds
     * @return list<int>
     */
    public function filterRequestIdsReadyToSend(array $requestIds): array
    {
        $requestIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $requestIds),
            static fn (int $id) => $id > 0
        )));
        if ($requestIds === []) {
            return [];
        }

        $cancelledItemStatusId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $draftQuotationStatusId = QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT);

        $activeItemCounts = DB::connection('procurement')->table('quotation_request_items')
            ->whereIn('quotation_request_id', $requestIds)
            ->where('status_id', '!=', $cancelledItemStatusId)
            ->selectRaw('quotation_request_id, COUNT(*) as cnt')
            ->groupBy('quotation_request_id')
            ->pluck('cnt', 'quotation_request_id')
            ->map(static fn ($cnt) => (int) $cnt)
            ->all();

        $assignedItemCounts = DB::connection('procurement')->table('quotation_request_items as qri')
            ->join('quotation_items as qi', 'qi.quotation_request_item_id', '=', 'qri.id')
            ->whereIn('qri.quotation_request_id', $requestIds)
            ->where('qri.status_id', '!=', $cancelledItemStatusId)
            ->selectRaw('qri.quotation_request_id, COUNT(DISTINCT qri.id) as cnt')
            ->groupBy('qri.quotation_request_id')
            ->pluck('cnt', 'quotation_request_id')
            ->map(static fn ($cnt) => (int) $cnt)
            ->all();

        $withDraftQuotations = DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->where('status_id', $draftQuotationStatusId)
            ->distinct()
            ->pluck('quotation_request_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        $withDraftSet = array_fill_keys($withDraftQuotations, true);

        $ready = [];
        foreach ($requestIds as $requestId) {
            $active = $activeItemCounts[$requestId] ?? 0;
            $assigned = $assignedItemCounts[$requestId] ?? 0;
            if ($active > 0 && $assigned === $active && isset($withDraftSet[$requestId])) {
                $ready[] = $requestId;
            }
        }

        return $ready;
    }

    private function sqlFor(string $key): ?string
    {
        if ($key === 'status' || $key === 'status_label') {
            return QuotationStatus::localizedLabelSqlExpr('qrs');
        }

        return self::LIST_COLUMNS[$key]['sql'] ?? null;
    }

    private function orderByColumn(Builder $query, string $sql, string $direction): void
    {
        $idColumn = self::USERNAME_ID_SQL[$sql] ?? null;
        if ($idColumn === null) {
            $query->orderBy($sql, $direction);

            return;
        }

        $ids = \App\Models\User::orderedIds($direction);
        if ($ids === []) {
            $query->orderBy($idColumn);

            return;
        }

        $cases = [];
        foreach ($ids as $index => $id) {
            $cases[] = 'WHEN '.$id.' THEN '.$index;
        }
        $else = $direction === 'asc' ? -1 : count($ids);
        $query->orderByRaw('CASE '.$idColumn.' '.implode(' ', $cases).' ELSE '.$else.' END');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withUsernames(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) ($row['created_by_user_id'] ?? 0);
            $ids[] = (int) ($row['person_in_charge_user_id'] ?? 0);
        }
        $names = User::usernamesByIds($ids);
        foreach ($rows as &$row) {
            $row['created_by_username'] = $names[(int) ($row['created_by_user_id'] ?? 0)] ?? null;
            $row['person_in_charge_username'] = $names[(int) ($row['person_in_charge_user_id'] ?? 0)] ?? null;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyUsernameCondition(Builder $query, string $idColumn, array $model, string $boolean): void
    {
        $type = strtolower((string) ($model['type'] ?? ''));
        $value = $model['filter'] ?? null;

        if ($type === 'blank') {
            $this->constrainIds($query, $idColumn, User::idsByUsername('notblank', ''), $boolean, true);

            return;
        }
        if ($type === 'notblank') {
            $this->constrainIds($query, $idColumn, User::idsByUsername('notblank', ''), $boolean, false);

            return;
        }
        if ($value === null || $value === '') {
            return;
        }

        $text = (string) $value;
        $lookup = in_array($type, ['equals', 'notequal', 'startswith', 'endswith', 'notcontains', 'lessthan', 'lessthanorequal', 'greaterthan', 'greaterthanorequal'], true)
            ? $type
            : 'contains';
        $this->constrainIds($query, $idColumn, User::idsByUsername($lookup, $text), $boolean, false);
    }

    /**
     * @param  list<int>  $ids
     */
    private function constrainIds(Builder $query, string $column, array $ids, string $boolean, bool $negate): void
    {
        if ($ids === [] && $negate) {
            return;
        }
        if ($ids === [] && ! $negate) {
            $query->{$boolean === 'orWhere' ? 'orWhereRaw' : 'whereRaw'}('1 = 0');

            return;
        }

        $chunks = array_chunk($ids, 2000);
        $wrap = $boolean === 'orWhere' ? 'orWhere' : 'where';
        $query->{$wrap}(function ($inner) use ($column, $chunks, $negate): void {
            foreach ($chunks as $index => $chunk) {
                $method = $index === 0
                    ? ($negate ? 'whereNotIn' : 'whereIn')
                    : ($negate ? 'whereNotIn' : 'orWhereIn');
                $inner->{$method}($column, $chunk);
            }
        });
    }

    private function searchableColFor(string $key): ?string
    {
        $col = self::LIST_COLUMNS[$key] ?? null;
        if (! $col || ! $col['searchable']) {
            return null;
        }

        return $this->sqlFor($key);
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyCondition(Builder $query, string $col, array $model, string $boolean = 'where'): void
    {
        if (isset(self::USERNAME_ID_SQL[$col])) {
            $this->applyUsernameCondition($query, self::USERNAME_ID_SQL[$col], $model, $boolean);

            return;
        }

        $type = strtolower((string) ($model['type'] ?? ''));
        $value = $model['filter'] ?? null;

        if ($type === 'blank') {
            $query->{$boolean}(fn ($q) => $q->whereNull($col)->orWhere($col, ''));

            return;
        }
        if ($type === 'notblank') {
            $query->{$boolean}(fn ($q) => $q->whereNotNull($col)->where($col, '<>', ''));

            return;
        }
        if ($value === null || $value === '') {
            return;
        }

        match ($type) {
            'equals' => $query->{$boolean}($col, '=', $value),
            'notequal' => $query->{$boolean}($col, '<>', $value),
            'startswith' => $query->{$boolean}($col, 'LIKE', $value.'%'),
            'endswith' => $query->{$boolean}($col, 'LIKE', '%'.$value),
            'lessthan' => $query->{$boolean}($col, '<', $value),
            'lessthanorequal' => $query->{$boolean}($col, '<=', $value),
            'greaterthan' => $query->{$boolean}($col, '>', $value),
            'greaterthanorequal' => $query->{$boolean}($col, '>=', $value),
            'notcontains' => $query->{$boolean}($col, 'NOT LIKE', '%'.$value.'%'),
            default => $query->{$boolean}($col, 'LIKE', '%'.$value.'%'),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function insertRequestItemsMany(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_request_items')->insert($rows);
    }

    public function findRequestItemById(int $id): ?object
    {
        return DB::connection('procurement')->table('quotation_request_items')->where('id', $id)->first();
    }

    public function deleteRequestItemById(int $id): int
    {
        return DB::connection('procurement')->table('quotation_request_items')->where('id', $id)->delete();
    }

    /**
     * @return array<int, mixed>
     */
    public function pluckArrRowIdsFromNonCancelledRequests(): array
    {
        return DB::connection('procurement')->table('quotation_request_items')
            ->join('quotation_requests', 'quotation_requests.id', '=', 'quotation_request_items.quotation_request_id')
            ->where('quotation_requests.status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED))
            ->whereNotNull('quotation_request_items.arr_row_id_pr')
            ->pluck('quotation_request_items.arr_row_id_pr')
            ->all();
    }

    public function touchRequestItemUpdatedAt(int $id): void
    {
        DB::connection('procurement')->table('quotation_request_items')->where('id', $id)->update(['updated_at' => now()]);
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public function touchRequestItemsUpdatedAtMany(array $ids): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $ids),
            static fn ($id) => $id > 0
        )));

        if ($normalized === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_request_items')->whereIn('id', $normalized)->update(['updated_at' => now()]);
    }

    public function countRequestItemsByRequestId(int $quotationRequestId): int
    {
        return DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $quotationRequestId)
            ->count();
    }
}
