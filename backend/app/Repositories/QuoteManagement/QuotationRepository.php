<?php

namespace App\Repositories\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Repositories\CurrencyRepository;
use App\Rules\QuoteManagementRule;
use App\Services\QuoteManagement\QuoteDeadlineMailService;
use App\Services\QuoteManagement\QuotationRequestService;
use Illuminate\Support\Facades\DB;
use Throwable;

class QuotationRepository
{
    private const BRAVO_CONNECTION = 'bravo';

    private const BRAVO_QR_DOC_CODE = 'QR';

    public static function supplierAssignmentKey(?int $customerId): string
    {
        return $customerId !== null && $customerId > 0 ? (string) $customerId : '';
    }

    /** @return array<string, string> */
    private static function supplierSortableColumns(): array
    {
        return [
            'code' => 'quotations.biz_doc_id_qr',
            'quotation_code' => 'quotations.biz_doc_id_qr',
            'request_date' => 'MAX(quotation_requests.request_date)',
            'expired_date' => 'quotations.expired_date',
            'quote_date' => 'quotations.biz_doc_id_qr',
            'company_code' => 'quotations.biz_doc_id_qr',
            'quotation_request_code' => 'MAX(quotation_requests.code)',
            'status' => QuotationStatus::localizedLabelSqlExpr('q_st'),
            'status_label' => QuotationStatus::localizedLabelSqlExpr('q_st'),
            'created_at' => 'quotations.created_at',
            'updated_at' => 'quotations.updated_at',
        ];
    }

    private static function isDocNoColumn(?string $column): bool
    {
        return in_array($column, ['code', 'quotation_code'], true);
    }

    /**
     * @return list<string>
     */
    public function bizDocIdsForExactDocNo(string $docNo): array
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::BRAVO_QR_DOC_CODE)
            ->where('DocNo', $docNo)
            ->selectRaw('CAST(BizDocId AS NVARCHAR(64)) AS biz_doc_id')
            ->pluck('biz_doc_id')
            ->map(static fn ($id) => trim((string) $id))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function bizDocIdsForDocNoLike(string $pattern): array
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::BRAVO_QR_DOC_CODE)
            ->where('DocNo', 'like', $pattern)
            ->selectRaw('CAST(BizDocId AS NVARCHAR(64)) AS biz_doc_id')
            ->pluck('biz_doc_id')
            ->map(static fn ($id) => trim((string) $id))
            ->filter()
            ->values()
            ->all();
    }

    public function docNoForBizDocId(?string $bizDocId): string
    {
        $bizDocId = trim((string) $bizDocId);
        if ($bizDocId === '') {
            return '';
        }

        return trim((string) ($this->mapBizDocFields([$bizDocId])[$bizDocId]['doc_no'] ?? ''));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortEnrichedRowsByDocNo(array $rows, string $order): array
    {
        $direction = $order === 'asc' ? 1 : -1;
        usort($rows, static function (array $left, array $right) use ($direction): int {
            return $direction * strcmp(
                (string) ($left['quotation_code'] ?? ''),
                (string) ($right['quotation_code'] ?? '')
            );
        });

        return $rows;
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private function applyDocNoFilterToGroupedQuery($query, string $value): void
    {
        $bizDocIds = $this->bizDocIdsForDocNoLike('%'.$value.'%');
        if ($bizDocIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('quotations.biz_doc_id_qr', $bizDocIds);
    }

    public function supplierEmployeeHasAssignedQuotations(int $customerId, int $responderUserId): bool
    {
        if ($responderUserId <= 0) {
            return false;
        }

        $bizDocIds = $this->bizDocIdsForCustomerId($customerId);
        if ($bizDocIds === []) {
            return false;
        }

        return DB::connection('procurement')->table('quotations')
            ->whereIn('biz_doc_id_qr', $bizDocIds)
            ->where('responder', $responderUserId)
            ->where('status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT))
            ->exists();
    }

    /**
     * @param  array{status: string, biz_doc_id_qr: string, created_at: mixed, expired_date?: string}  $quotationData
     * @param  array<int, array{quotation_request_item_id: int, row_id_qr: string, created_at: mixed}>  $items
     */
    public function insertWithItems(array $quotationData, array $items): int
    {
        $normalized = $this->normalizeQuotationInsertRow($quotationData);
        $quotationId = DB::connection('procurement')->table('quotations')->insertGetId($normalized);

        if ($items !== []) {
            $rows = array_map(
                fn ($item) => array_merge($this->normalizeQuotationItemInsertRow($item), ['quotation_id' => $quotationId]),
                $items
            );
            DB::connection('procurement')->table('quotation_items')->insert($rows);
        }

        $statusId = (int) ($normalized['status_id'] ?? 0);
        if ($statusId > 0) {
            $this->syncBizDocDocStatusForQuotation($quotationId, $statusId);
        }

        return $quotationId;
    }

    /**
     * Tìm tất cả quotation_id liên kết với một quotation_request.
     *
     * @return list<int>
     */
    public function findIdsByRequestId(int $requestId): array
    {
        return DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Trả về danh sách request_id chưa có nhà cung cấp nào được gán.
     * Dùng để validate trước khi gửi yêu cầu báo giá.
     *
     * @param  array<int, int>  $requestIds
     * @return list<int> request_ids chưa có quotation nào
     */
    public function getRequestIdsWithoutQuotations(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $withQuotations = DB::connection('procurement')->table('quotation_items')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->whereIn('quotation_request_items.quotation_request_id', $requestIds)
            ->distinct()
            ->pluck('quotation_request_items.quotation_request_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        return array_values(array_diff($requestIds, $withQuotations));
    }

    /**
     * Map [quotation_request_item_id => [company_code, ...]] cho nhiều items.
     * Dùng để hiển thị nhà cung cấp đã được chọn cho từng sản phẩm.
     *
     * @param  array<int, int>  $itemIds
     * @return array<int, list<string>>
     */
    public function groupSuppliersByItemIds(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $rows = DB::connection('procurement')->table('quotation_items')
            ->join('quotations', 'quotations.id', '=', 'quotation_items.quotation_id')
            ->whereIn('quotation_items.quotation_request_item_id', $itemIds)
            ->select([
                'quotation_items.quotation_request_item_id',
                'quotations.biz_doc_id_qr',
            ])
            ->get();

        $bizMap = $this->mapBizDocFields($rows->pluck('biz_doc_id_qr')->all());
        $grouped = [];
        foreach ($rows as $row) {
            $id = (int) $row->quotation_request_item_id;
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            $key = self::supplierAssignmentKey((int) ($bizMap[$bizDocId]['customer_id'] ?? 0));
            if ($key !== '') {
                $grouped[$id][] = $key;
            }
        }

        return $grouped;
    }

    /**
     * Supplier → sorted item IDs cho một quotation_request.
     * Dùng để so sánh trước khi update.
     *
     * @return array<string, list<int>>
     */
    public function groupItemsBySupplierForRequest(int $requestId): array
    {
        $rows = DB::connection('procurement')->table('quotations')
            ->join('quotation_items', 'quotation_items.quotation_id', '=', 'quotations.id')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->where('quotation_request_items.quotation_request_id', $requestId)
            ->select([
                'quotations.biz_doc_id_qr',
                'quotation_items.quotation_request_item_id',
            ])
            ->get();

        $bizMap = $this->mapBizDocFields($rows->pluck('biz_doc_id_qr')->all());
        $result = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            $key = self::supplierAssignmentKey((int) ($bizMap[$bizDocId]['customer_id'] ?? 0));
            if ($key === '') {
                continue;
            }
            $result[$key][] = (int) $row->quotation_request_item_id;
        }
        foreach ($result as &$ids) {
            sort($ids);
        }

        return $result;
    }

    /**
     * quotation_id + code theo company_code cho một yêu cầu báo giá.
     *
     * @return array<string, array{id: int, code: string}>
     */
    public function mapQuotationsBySupplierForRequest(int $requestId): array
    {
        $rows = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->select(['quotations.id', 'quotations.biz_doc_id_qr'])
            ->get();

        $bizMap = $this->mapBizDocFields($rows->pluck('biz_doc_id_qr')->all());
        $map = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            $key = self::supplierAssignmentKey((int) ($bizMap[$bizDocId]['customer_id'] ?? 0));
            if ($key === '' || isset($map[$key])) {
                continue;
            }
            $map[$key] = [
                'id' => (int) $row->id,
                'code' => (string) ($bizMap[$bizDocId]['doc_no'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * quotation_id + code theo company_code (Bravo Code) — dùng gửi mail NCC.
     *
     * @return array<string, array{id: int, code: string}>
     */
    public function mapQuotationsByCompanyCodeForRequest(int $requestId): array
    {
        $rows = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->select(['quotations.id', 'quotations.biz_doc_id_qr'])
            ->get();

        $bizMap = $this->mapBizDocFields($rows->pluck('biz_doc_id_qr')->all());
        $map = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            $companyCode = trim((string) ($bizMap[$bizDocId]['company_code'] ?? ''));
            if ($companyCode === '' || isset($map[$companyCode])) {
                continue;
            }
            $map[$companyCode] = [
                'id' => (int) $row->id,
                'code' => (string) ($bizMap[$bizDocId]['doc_no'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $requestItemIds
     * @param  array<int, string>  $requestItemRowIdsQr
     */
    public function insertItemsForQuotation(
        int $quotationId,
        array $requestItemIds,
        mixed $createdAt,
        string $status = 'draft',
        array $requestItemRowIdsQr = [],
    ): void {
        if ($requestItemIds === []) {
            return;
        }

        $statusId = QuotationStatus::idOf($status);
        $rows = array_map(function (int $itemId) use ($quotationId, $statusId, $createdAt, $requestItemRowIdsQr): array {
            $rowIdQr = self::normalizeRowIdQr($requestItemRowIdsQr[$itemId] ?? null);
            if ($rowIdQr === '') {
                throw new \InvalidArgumentException("row_id_qr is required for quotation_request_item_id={$itemId}");
            }

            return [
                'quotation_id' => $quotationId,
                'quotation_request_item_id' => $itemId,
                'row_id_qr' => $rowIdQr,
                'status_id' => $statusId,
                'created_at' => $createdAt,
            ];
        }, $requestItemIds);

        DB::connection('procurement')->table('quotation_items')->insert($rows);
    }

    /**
     * @param  array<int, int>  $requestItemIds
     * @return list<string>
     */
    public function pluckRowIdsQrByQuotationAndRequestItemIds(int $quotationId, array $requestItemIds): array
    {
        if ($requestItemIds === []) {
            return [];
        }

        $rowIdSet = [];
        $rawValues = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('quotation_request_item_id', $requestItemIds)
            ->pluck('row_id_qr');

        foreach ($rawValues as $raw) {
            $rowId = self::normalizeRowIdQr($raw);
            if ($rowId !== '') {
                $rowIdSet[$rowId] = true;
            }
        }

        return array_keys($rowIdSet);
    }

    /**
     * @return list<string>
     */
    public function pluckAllRowIdsQrForQuotation(int $quotationId): array
    {
        $rowIdSet = [];
        foreach (DB::connection('procurement')->table('quotation_items')->where('quotation_id', $quotationId)->pluck('row_id_qr') as $raw) {
            $rowId = self::normalizeRowIdQr($raw);
            if ($rowId !== '') {
                $rowIdSet[$rowId] = true;
            }
        }

        return array_keys($rowIdSet);
    }

    public function bizDocIdQrForQuotation(int $quotationId): string
    {
        return trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
    }

    /**
     * @param  array<int, int>  $requestItemIds
     */
    public function deleteItemsByQuotationAndRequestItemIds(int $quotationId, array $requestItemIds): void
    {
        if ($requestItemIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('quotation_request_item_id', $requestItemIds)
            ->delete();
    }

    public function quotationHasItems(int $quotationId): bool
    {
        return DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->exists();
    }

    /**
     * Xóa các quotation theo ID (quotation_items cascade via FK).
     *
     * @param  array<int, int>  $ids
     */
    public function deleteByIds(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        DB::connection('procurement')->table('quotations')->whereIn('id', $ids)->delete();
    }

    /**
     * Xóa các quotation không còn quotation_item nào.
     * Gọi sau khi xóa quotation_request_item (quotation_items đã cascade delete).
     */
    public function deleteOrphaned(): void
    {
        DB::connection('procurement')->table('quotations')
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('quotation_items')
                    ->whereColumn('quotation_items.quotation_id', 'quotations.id');
            })
            ->delete();
    }

    /**
     * Đồng bộ expired_date xuống quotations thuộc các request_id cho trước.
     * Path: quotation_requests → quotation_request_items → quotation_items → quotations
     *
     * @param  array<int, int>  $requestIds
     */
    public function bulkUpdateExpiredDateByRequestIds(array $requestIds, string $expiredDate): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->update(['expired_date' => $expiredDate, 'updated_at' => now()]);
    }

    /**
     * Chỉ hạ hạn quotation đang vượt quá hạn RFQ mới (không cascade lên / ghi đè hạn ngắn hơn).
     *
     * @param  array<int, int>  $requestIds
     */
    public function bulkClampExpiredDateNotAfterByRequestIds(array $requestIds, string $maxExpiredDate): void
    {
        if ($requestIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->whereNotNull('expired_date')
            ->whereDate('expired_date', '>', $maxExpiredDate)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_DRAFT,
                QuotationStatus::SLUG_PENDING_RESPONSE,
                QuotationStatus::SLUG_RETURNED,
                QuotationStatus::SLUG_PENDING_EVALUATION,
            ]))
            ->update(['expired_date' => $maxExpiredDate, 'updated_at' => now()]);
    }

    public function updateExpiredDateById(int $quotationId, string $expiredDate): void
    {
        if ($quotationId < 1) {
            return;
        }

        DB::connection('procurement')->table('quotations')
            ->where('id', $quotationId)
            ->update(['expired_date' => $expiredDate, 'updated_at' => now()]);
    }

    /**
     * Khi rút hạn quotation: kéo EstimatedQuotationDate (Bravo) xuống không vượt maxDate.
     * null EstimatedQuotationDate bỏ qua. Trả về số dòng đã clamp.
     *
     * @return int
     */
    public function clampEstimatedQuotationDatesNotAfterForQuotation(
        int $quotationId,
        string $maxDate,
        ?int $actorUserId = null,
        string $reason = 'clamp_to_quotation_expired',
    ): int {
        $maxDate = trim($maxDate);
        if ($quotationId < 1 || $maxDate === '') {
            return 0;
        }

        try {
            $maxDate = QuoteManagementRule::normalizeDateString($maxDate);
        } catch (Throwable) {
            return 0;
        }

        $items = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereNotNull('row_id_qr')
            ->where('row_id_qr', '!=', '')
            ->get(['id', 'row_id_qr']);

        if ($items->isEmpty()) {
            return 0;
        }

        $rowIdByItemId = [];
        $rowIds = [];
        foreach ($items as $item) {
            $rowId = self::normalizeRowIdQr($item->row_id_qr ?? null);
            if ($rowId === '') {
                continue;
            }
            $rowIdByItemId[(int) $item->id] = $rowId;
            $rowIds[$rowId] = true;
        }

        if ($rowIds === []) {
            return 0;
        }

        $rowIdList = array_keys($rowIds);
        $placeholders = implode(',', array_fill(0, count($rowIdList), '?'));
        $detailsByRowId = [];
        try {
            foreach (DB::connection(self::BRAVO_CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->whereRaw('CONVERT(VARCHAR(64), RowId) IN ('.$placeholders.')', $rowIdList)
                ->selectRaw('CONVERT(VARCHAR(64), RowId) AS row_id, EstimatedQuotationDate AS estimated_quotation_date')
                ->get() as $detail) {
                $detailsByRowId[trim((string) $detail->row_id)] = $detail->estimated_quotation_date ?? null;
            }
        } catch (Throwable) {
            return 0;
        }

        $clamped = 0;
        $audit = app(QuoteDeadlineMailService::class);

        foreach ($rowIdByItemId as $itemId => $rowId) {
            if (! isset($detailsByRowId[$rowId])) {
                continue;
            }

            $raw = $detailsByRowId[$rowId];
            if ($raw === null || $raw === '') {
                continue;
            }

            try {
                if ($raw instanceof \DateTimeInterface) {
                    $estimated = $raw->format('Y-m-d');
                } else {
                    $estimated = QuoteManagementRule::normalizeDateString((string) $raw);
                }
            } catch (Throwable) {
                continue;
            }

            if ($estimated <= $maxDate) {
                continue;
            }

            try {
                DB::connection(self::BRAVO_CONNECTION)
                    ->table('B30BizDocDetail')
                    ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowId])
                    ->update(['EstimatedQuotationDate' => $maxDate]);
            } catch (Throwable) {
                continue;
            }

            $audit->logChange(
                'quotation_item',
                $itemId,
                $estimated,
                $maxDate,
                $actorUserId,
                'estimated_quotation_date',
                $reason,
            );
            $clamped++;
        }

        return $clamped;
    }

    /**
     * Clamp EstimatedQuotationDate cho mọi quotation thuộc RFQ theo expired_date hiện tại của từng phiếu.
     *
     * @param  list<int>  $requestIds
     */
    public function clampEstimatedQuotationDatesNotAfterByRequestIds(
        array $requestIds,
        ?int $actorUserId = null,
        string $reason = 'clamp_after_rfq_deadline_reduce',
    ): int {
        $requestIds = array_values(array_filter(array_map('intval', $requestIds), static fn ($id) => $id > 0));
        if ($requestIds === []) {
            return 0;
        }

        $quotations = DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->whereNotNull('expired_date')
            ->get(['id', 'expired_date']);

        $total = 0;
        foreach ($quotations as $quotation) {
            $maxDate = trim((string) ($quotation->expired_date ?? ''));
            if ($maxDate === '') {
                continue;
            }
            $total += $this->clampEstimatedQuotationDatesNotAfterForQuotation(
                (int) $quotation->id,
                $maxDate,
                $actorUserId,
                $reason,
            );
        }

        return $total;
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function bulkUpdateItemStatusByRequestIds(
        array $requestIds,
        string $fromStatus,
        string $toStatus,
    ): void {
        if ($requestIds === []) {
            return;
        }

        DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestIds): void {
                $q->select('id')->from('quotations')->whereIn('quotation_request_id', $requestIds);
            })
            ->where('status_id', QuotationStatus::idOf($fromStatus))
            ->update(['status_id' => QuotationStatus::idOf($toStatus), 'updated_at' => now()]);
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function bulkSendQuotationsByRequestIds(
        array $requestIds,
        string $fromStatus,
        string $toStatus,
        ?string $quoteDate = null,
    ): void {
        if ($requestIds === []) {
            return;
        }

        $updates = [
            'status_id' => QuotationStatus::idOf($toStatus),
            'updated_at' => now(),
        ];
        DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->where('status_id', QuotationStatus::idOf($fromStatus))
            ->update($updates);

        $this->syncBizDocDocStatusForQuotationsOnRequestIds(
            $requestIds,
            QuotationStatus::idOf($toStatus),
        );

        if ($quoteDate !== null) {
            $bizDocIds = DB::connection('procurement')->table('quotations')
                ->whereIn('quotation_request_id', $requestIds)
                ->where('status_id', QuotationStatus::idOf($toStatus))
                ->pluck('biz_doc_id_qr')
                ->map(static fn ($id) => trim((string) $id))
                ->filter()
                ->unique()
                ->values()
                ->all();

            foreach ($bizDocIds as $bizDocId) {
                $this->updateBizDocById($bizDocId, ['DocDate' => $quoteDate]);
            }
        }
    }

    /**
     * Cancel all quotations and items linked to RFQ ids.
     *
     * @param  array<int, int>  $requestIds
     */
    public function bulkCancelByRequestIds(array $requestIds): void
    {
        if ($requestIds === []) {
            return;
        }

        $quotationIds = DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($quotationIds !== []) {
            $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
            $now = now();

            DB::connection('procurement')->table('quotation_items')
                ->whereIn('quotation_id', $quotationIds)
                ->update([
                    'status_id' => $cancelledId,
                    'updated_at' => $now,
                ]);

            DB::connection('procurement')->table('quotations')
                ->whereIn('id', $quotationIds)
                ->update([
                    'status_id' => $cancelledId,
                    'updated_at' => $now,
                ]);

            $this->syncBizDocDocStatusForQuotationIds($quotationIds);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function updateQuotationStatusById(int $quotationId, int $statusId, array $extra = []): int
    {
        if ($quotationId < 1) {
            return 0;
        }

        $updates = array_merge([
            'status_id' => $statusId,
            'updated_at' => now(),
        ], $extra);

        $affected = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->update($updates);
        if ($affected > 0) {
            $this->syncBizDocDocStatusForQuotation($quotationId, $statusId);
        }

        return $affected;
    }

    /**
     * Danh sách báo giá của nhà cung cấp theo tax_reg_no.
     * Chỉ trả về bản ghi mà quotation_requests đã có request_date và expired_date.
     * Dùng GROUP BY để tránh duplicate khi JOIN qua quotation_items.
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listForSupplier(
        int $customerId,
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        ?string $search,
        array $filters,
        ?string $status = null,
        ?int $responderUserId = null,
    ): array {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('q_st');

        $bizDocIds = $this->bizDocIdsForCustomerId($customerId);
        if ($bizDocIds === []) {
            return ['items' => [], 'total' => 0];
        }

        $query = DB::connection('procurement')->table('quotations')
            ->join('quotation_statuses as q_st', 'q_st.id', '=', 'quotations.status_id')
            ->join('quotation_items', 'quotation_items.quotation_id', '=', 'quotations.id')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->join('quotation_requests', 'quotation_requests.id', '=', 'quotation_request_items.quotation_request_id')
            ->select([
                'quotations.id',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
                DB::raw('MAX(quotation_requests.request_date) AS request_date'),
                DB::raw('MAX(quotation_requests.expired_date) AS quotation_request_expired_date'),
                DB::raw('MAX(quotation_requests.code) AS quotation_request_code'),
                DB::raw('MAX(quotation_requests.person_in_charge_user_id) AS person_in_charge_user_id'),
            ])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->whereIn('quotations.biz_doc_id_qr', $bizDocIds)
            ->whereNotNull('quotation_requests.request_date')
            ->whereNotNull('quotation_requests.expired_date')
            ->where('quotations.status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT))
            ->when($responderUserId !== null && $responderUserId > 0, fn ($q) => $q->where('quotations.responder', $responderUserId))
            ->when($status !== null, fn ($q) => $q->where('quotations.status_id', QuotationStatus::idOf($status)));

        if (! $this->wherePersonInChargeExists($query)) {
            return ['items' => [], 'total' => 0];
        }

        $query
            ->groupBy([
                'quotations.id',
                'quotations.status_id',
                'q_st.name_vi',
                'q_st.name_en',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
            ]);

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $sortCols = self::supplierSortableColumns();
            $docNoBizDocIds = $this->bizDocIdsForDocNoLike('%'.$kw.'%');
            $query->having(function ($q) use ($kw, $sortCols, $docNoBizDocIds): void {
                if ($docNoBizDocIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($docNoBizDocIds), '?'));
                    $q->whereRaw('quotations.biz_doc_id_qr IN ('.$placeholders.')', $docNoBizDocIds);
                }
                $q->orWhereRaw($sortCols['quotation_request_code'].' LIKE ?', ['%'.$kw.'%']);
                $this->orHavingUserId($q, 'MAX(quotation_requests.person_in_charge_user_id)', $kw);
                $this->orHavingUserId($q, 'MAX(quotations.responder)', $kw);
            });
        }

        $sortCols = self::supplierSortableColumns();
        foreach ($filters as $col => $model) {
            if (! is_string($col) || ! is_array($model)) {
                continue;
            }
            $value = trim((string) ($model['filter'] ?? ''));
            if ($value === '') {
                continue;
            }
            if (self::isDocNoColumn($col)) {
                $this->applyDocNoFilterToGroupedQuery($query, $value);

                continue;
            }
            if ($col === 'status' || $col === 'status_label') {
                $query->where(function ($q) use ($value): void {
                    $q->where('q_st.name_vi', 'like', '%'.$value.'%')
                        ->orWhere('q_st.name_en', 'like', '%'.$value.'%')
                        ->orWhereRaw(QuotationStatus::slugSqlExpr('q_st').' LIKE ?', ['%'.$value.'%']);
                });

                continue;
            }
            if ($col === 'person_in_charge_username' || $col === 'responder_username') {
                $expr = $col === 'person_in_charge_username'
                    ? 'MAX(quotation_requests.person_in_charge_user_id)'
                    : 'MAX(quotations.responder)';
                $this->havingUserId($query, $expr, $value);

                continue;
            }
            if (! isset($sortCols[$col])) {
                continue;
            }
            $sqlCol = $sortCols[$col];
            $query->havingRaw($sqlCol.' LIKE ?', ['%'.$value.'%']);
        }

        $validOrder = $order === 'asc' ? 'asc' : 'desc';
        if (self::isDocNoColumn($sort)) {
            $allItems = $this->sortEnrichedRowsByDocNo(
                $this->enrichQuotationRows($query->get()->map(fn ($r) => (array) $r)->all()),
                $validOrder
            );
            $total = count($allItems);
            $items = array_slice($allItems, ($page - 1) * $perPage, $perPage);

            return ['items' => $items, 'total' => $total];
        }

        $total = (int) DB::connection($query->getConnection()->getName())
            ->table(DB::raw("({$query->toSql()}) AS sub"))
            ->mergeBindings($query)
            ->count();

        if ($sort === 'person_in_charge_username' || $sort === 'responder_username') {
            $expr = $sort === 'person_in_charge_username'
                ? 'MAX(quotation_requests.person_in_charge_user_id)'
                : 'MAX(quotations.responder)';
            $this->orderByUserId($query, $expr, $validOrder);
        } elseif ($sort !== null && isset($sortCols[$sort])) {
            $query->orderByRaw($sortCols[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw(QuotationStatus::workflowOrderSql('quotations.status_id'))->orderByDesc('quotations.id');
        }

        $items = $this->enrichQuotationRows(
            $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->map(fn ($r) => (array) $r)->all()
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Chi tiết một báo giá NCC — header lấy từ B30BizDoc (QR) qua enrichQuotationRows.
     *
     * @return array<string, mixed>|null
     */
    public function findForSupplier(int $quotationId, int $customerId, ?int $responderUserId = null): ?array
    {
        $bizDocIds = $this->bizDocIdsForCustomerId($customerId);
        if ($bizDocIds === []) {
            return null;
        }

        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('q_st');

        $row = DB::connection('procurement')->table('quotations')
            ->join('quotation_statuses as q_st', 'q_st.id', '=', 'quotations.status_id')
            ->join('quotation_items', 'quotation_items.quotation_id', '=', 'quotations.id')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->join('quotation_requests', 'quotation_requests.id', '=', 'quotation_request_items.quotation_request_id')
            ->where('quotations.id', $quotationId)
            ->whereIn('quotations.biz_doc_id_qr', $bizDocIds)
            ->whereNotNull('quotation_requests.request_date')
            ->whereNotNull('quotation_requests.expired_date')
            ->where('quotations.status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT))
            ->when($responderUserId !== null && $responderUserId > 0, fn ($q) => $q->where('quotations.responder', $responderUserId))
            ->where(function ($inner): void {
                $ids = \App\Models\User::allIds();
                if ($ids === []) {
                    $inner->whereRaw('1 = 0');

                    return;
                }
                foreach (array_chunk($ids, 2000) as $index => $chunk) {
                    $inner->{$index === 0 ? 'whereIn' : 'orWhereIn'}('quotation_requests.person_in_charge_user_id', $chunk);
                }
            })
            ->select([
                'quotations.id',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
                DB::raw('MAX(quotation_requests.request_date) AS request_date'),
                DB::raw('MAX(quotation_requests.expired_date) AS quotation_request_expired_date'),
                DB::raw('MAX(quotation_requests.code) AS quotation_request_code'),
                DB::raw('MAX(quotation_requests.person_in_charge_user_id) AS person_in_charge_user_id'),
            ])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->groupBy([
                'quotations.id',
                'quotations.status_id',
                'q_st.name_vi',
                'q_st.name_en',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
            ])
            ->first();

        if ($row === null) {
            return null;
        }

        $items = $this->enrichQuotationRows([(array) $row]);

        return $items[0] ?? null;
    }

    /**
     * Danh sách toàn bộ báo giá (nội bộ PMSX) — không lọc theo MST NCC, gồm cả draft.
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listAll(
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        ?string $search,
        array $filters,
        ?string $status = null,
        ?int $quotationRequestId = null,
        ?\Closure $applyRequestScope = null,
    ): array {
        [$statusSelect, $statusLabelSelect] = QuotationStatus::selectSqlFragments('q_st');

        $query = DB::connection('procurement')->table('quotations')
            ->join('quotation_statuses as q_st', 'q_st.id', '=', 'quotations.status_id')
            ->join('quotation_items', 'quotation_items.quotation_id', '=', 'quotations.id')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->join('quotation_requests', 'quotation_requests.id', '=', 'quotation_request_items.quotation_request_id')
            ->select([
                'quotations.id',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
                DB::raw('MAX(quotation_requests.request_date) AS request_date'),
                DB::raw('MAX(quotation_requests.expired_date) AS quotation_request_expired_date'),
                DB::raw('MAX(quotation_requests.id) AS quotation_request_id'),
                DB::raw('MAX(quotation_requests.code) AS quotation_request_code'),
                DB::raw('MAX(quotation_requests.created_by_user_id) AS created_by_user_id'),
                DB::raw('MAX(quotation_requests.person_in_charge_user_id) AS person_in_charge_user_id'),
            ])
            ->selectRaw($statusSelect)
            ->selectRaw($statusLabelSelect)
            ->when($quotationRequestId !== null, fn ($q) => $q->where('quotation_requests.id', $quotationRequestId))
            ->when($status !== null, fn ($q) => $q->where('quotations.status_id', QuotationStatus::idOf($status)))
            ->groupBy([
                'quotations.id',
                'quotations.status_id',
                'q_st.name_vi',
                'q_st.name_en',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.responder',
                'quotations.created_at',
                'quotations.updated_at',
            ]);

        if ($applyRequestScope !== null) {
            $applyRequestScope($query);
        }

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $sortCols = self::supplierSortableColumns();
            $docNoBizDocIds = $this->bizDocIdsForDocNoLike('%'.$kw.'%');
            $query->having(function ($q) use ($kw, $sortCols, $docNoBizDocIds): void {
                if ($docNoBizDocIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($docNoBizDocIds), '?'));
                    $q->whereRaw('quotations.biz_doc_id_qr IN ('.$placeholders.')', $docNoBizDocIds);
                }
                $q->orWhereRaw($sortCols['quotation_request_code'].' LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw($sortCols['company_code'].' LIKE ?', ['%'.$kw.'%']);
                $this->orHavingUserId($q, 'MAX(quotation_requests.person_in_charge_user_id)', $kw);
                $this->orHavingUserId($q, 'MAX(quotations.responder)', $kw);
            });
        }

        $sortCols = self::supplierSortableColumns();
        foreach ($filters as $col => $model) {
            if (! is_string($col) || ! is_array($model)) {
                continue;
            }
            $value = trim((string) ($model['filter'] ?? ''));
            if ($value === '') {
                continue;
            }
            if (self::isDocNoColumn($col)) {
                $this->applyDocNoFilterToGroupedQuery($query, $value);

                continue;
            }
            if ($col === 'status' || $col === 'status_label') {
                $query->where(function ($q) use ($value): void {
                    $q->where('q_st.name_vi', 'like', '%'.$value.'%')
                        ->orWhere('q_st.name_en', 'like', '%'.$value.'%')
                        ->orWhereRaw(QuotationStatus::slugSqlExpr('q_st').' LIKE ?', ['%'.$value.'%']);
                });

                continue;
            }
            if ($col === 'person_in_charge_username' || $col === 'responder_username') {
                $expr = $col === 'person_in_charge_username'
                    ? 'MAX(quotation_requests.person_in_charge_user_id)'
                    : 'MAX(quotations.responder)';
                $this->havingUserId($query, $expr, $value);

                continue;
            }
            if (! isset($sortCols[$col])) {
                continue;
            }
            $sqlCol = $sortCols[$col];
            $query->havingRaw($sqlCol.' LIKE ?', ['%'.$value.'%']);
        }

        $validOrder = $order === 'asc' ? 'asc' : 'desc';
        if (self::isDocNoColumn($sort)) {
            $allItems = $this->sortEnrichedRowsByDocNo(
                $this->enrichQuotationRows($query->get()->map(fn ($r) => (array) $r)->all()),
                $validOrder
            );
            $total = count($allItems);
            $items = array_slice($allItems, ($page - 1) * $perPage, $perPage);

            return ['items' => $items, 'total' => $total];
        }

        $total = (int) DB::connection($query->getConnection()->getName())
            ->table(DB::raw("({$query->toSql()}) AS sub"))
            ->mergeBindings($query)
            ->count();

        if ($sort === 'person_in_charge_username' || $sort === 'responder_username') {
            $expr = $sort === 'person_in_charge_username'
                ? 'MAX(quotation_requests.person_in_charge_user_id)'
                : 'MAX(quotations.responder)';
            $this->orderByUserId($query, $expr, $validOrder);
        } elseif ($sort !== null && isset($sortCols[$sort])) {
            $query->orderByRaw($sortCols[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw(QuotationStatus::workflowOrderSql('quotations.status_id'))->orderByDesc('quotations.id');
        }

        $items = $this->enrichQuotationRows(
            $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->map(fn ($r) => (array) $r)->all()
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Chi tiết dòng báo giá theo quotation (nội bộ, không kiểm tra MST).
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listItemsByQuotationId(
        int $quotationId,
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        array $filters,
    ): array {
        [$itemStatusSelect, $itemStatusLabelSelect] = QuotationStatus::selectSqlFragments('qis');
        [$requestItemStatusSelect, $requestItemStatusLabelSelect] = QuotationStatus::selectSqlFragments('qris', 'request_item_status');

        $sortableFields = [
            'request_project_code', 'item_group_name', 'item_name', 'specification', 'manufacturer', 'unit', 'request_quantity',
            'request_pakd_estimated_quotation_date', 'request_pakd_specifications', 'request_pakd_remark', 'moq',
        ];
        $filterableFields = $sortableFields;

        $rows = DB::connection('procurement')->table('quotation_items as qi')
            ->join('quotation_statuses as qis', 'qis.id', '=', 'qi.status_id')
            ->join('quotation_request_items as qri', 'qri.id', '=', 'qi.quotation_request_item_id')
            ->join('quotation_statuses as qris', 'qris.id', '=', 'qri.status_id')
            ->where('qi.quotation_id', $quotationId)
            ->select([
                'qi.id',
                'qi.quotation_request_item_id',
                'qi.row_id_qr',
                'qri.arr_row_id_pr AS request_arr_row_id_pr',
                DB::raw('qri.cancel_reason AS request_cancel_reason'),
                'qi.lead_time_days',
                'qi.origin',
                'qi.manufacturer',
                'qi.invoice_item_name',
                'qi.quote_valid_until',
                'qi.supplier_unit',
            ])
            ->selectRaw($itemStatusSelect)
            ->selectRaw($itemStatusLabelSelect)
            ->selectRaw($requestItemStatusSelect)
            ->selectRaw($requestItemStatusLabelSelect)
            ->orderBy('qi.id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $requestService = app(QuotationRequestService::class);
        $currencyContext = $this->currencyContextForQuotation($quotationId);
        $items = $requestService->mergeHydratedQuotationRowsForInternalList(
            $rows,
            $currencyContext['map'],
            $currencyContext['biz_doc_id_qr'] !== '' ? $currencyContext['biz_doc_id_qr'] : null,
        );
        $items = $requestService->applyHydratedItemFilters($items, $filters, $filterableFields);
        $items = $requestService->applyHydratedItemSort($items, $sort, $order, $sortableFields);
        $items = $requestService->appendOriginNames($items);

        return $requestService->paginateHydratedItems($items, $page, $perPage);
    }

    /**
     * Danh sách sản phẩm cần báo giá (hỗ trợ pagination, sort, filter cho AG Grid).
     * Xác minh quotation thuộc đúng supplier.
     *
     * Cột: item_name, unit, request_quantity (từ quotation_request_items),
     *       moq (từ quotation_items — input của NCC).
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int, currency: array{code: string, exchange_rate: ?float}}|null null nếu không có quyền
     */
    public function listItemsForReply(
        int $quotationId,
        int $customerId,
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        array $filters,
    ): ?array {
        $bizDocIds = $this->bizDocIdsForCustomerId($customerId);
        if ($bizDocIds === []) {
            return null;
        }

        $quotation = DB::connection('procurement')->table('quotations as q')
            ->join('quotation_requests as qr', 'qr.id', '=', 'q.quotation_request_id')
            ->where('q.id', $quotationId)
            ->whereIn('q.biz_doc_id_qr', $bizDocIds)
            ->select([
                'q.id',
                'q.status_id',
                'q.expired_date',
                'qr.expired_date as rfq_expired_date',
            ])
            ->first();

        if ($quotation === null
            || QuotationStatus::slugOf((int) $quotation->status_id) === QuotationStatus::SLUG_DRAFT) {
            return null;
        }

        [$itemStatusSelect, $itemStatusLabelSelect] = QuotationStatus::selectSqlFragments('qis');

        $sortableFields = [
            'item_name', 'specification', 'manufacturer', 'unit', 'request_quantity', 'moq',
            'request_pakd_specifications', 'request_pakd_remark',
        ];
        $filterableFields = $sortableFields;

        $rows = DB::connection('procurement')->table('quotation_items as qi')
            ->join('quotation_statuses as qis', 'qis.id', '=', 'qi.status_id')
            ->join('quotation_request_items as qri', 'qri.id', '=', 'qi.quotation_request_item_id')
            ->where('qi.quotation_id', $quotationId)
            ->select([
                'qi.id',
                'qi.quotation_request_item_id',
                'qi.row_id_qr',
                'qri.arr_row_id_pr AS request_arr_row_id_pr',
                'qi.lead_time_days',
                'qi.origin',
                'qi.manufacturer',
                'qi.invoice_item_name',
                'qi.quote_valid_until',
                'qi.supplier_unit',
            ])
            ->selectRaw($itemStatusSelect)
            ->selectRaw($itemStatusLabelSelect)
            ->orderBy('qi.id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $requestService = app(QuotationRequestService::class);
        $currencyContext = $this->currencyContextForQuotation($quotationId);
        $items = $requestService->mergeHydratedQuotationRowsForReply(
            $rows,
            $currencyContext['map'],
            $currencyContext['biz_doc_id_qr'] !== '' ? $currencyContext['biz_doc_id_qr'] : null,
            isset($quotation->rfq_expired_date) ? (string) $quotation->rfq_expired_date : null,
            isset($quotation->expired_date) ? (string) $quotation->expired_date : null,
            QuotationStatus::slugOf((int) $quotation->status_id),
        );
        $items = $requestService->applyHydratedItemFilters($items, $filters, $filterableFields);
        $items = $requestService->applyHydratedItemSort($items, $sort, $order, $sortableFields);
        $items = $requestService->appendOriginNames($items);

        $currencyCode = $currencyContext['currency_code'];
        $exchangeRate = $currencyContext['map'][$currencyContext['biz_doc_id_qr']]['exchange_rate'] ?? null;

        return [
            ...$requestService->paginateHydratedItems($items, $page, $perPage),
            'currency' => ['code' => $currencyCode, 'exchange_rate' => $currencyCode === 'VND' ? 1.0 : $exchangeRate],
        ];
    }

    public function assignResponder(int $quotationId, int $responderId, string $currencyCode, ?float $currencyRate = null): void
    {
        $bizDocId = trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
        if ($bizDocId !== '') {
            $this->updateBizDocById($bizDocId, [
                'CurrencyCode' => strtoupper(trim($currencyCode)),
                'ExchangeRate' => self::resolveBravoExchangeRate(strtoupper(trim($currencyCode)), $currencyRate),
            ]);
        }

        DB::connection('procurement')->table('quotations')
            ->where('id', $quotationId)
            ->update([
                'responder' => $responderId,
                'updated_at' => now(),
            ]);
    }

    /**
     * @return array{code: string, request_code: string, person_in_charge_user_id?: int}|null
     */
    public function findMailContext(int $quotationId, bool $withPersonInCharge = false): ?array
    {
        $select = $withPersonInCharge
            ? 'q.biz_doc_id_qr, qr.code as request_code, qr.person_in_charge_user_id, qr.created_by_user_id'
            : 'q.biz_doc_id_qr, qr.code as request_code';

        $row = DB::connection('procurement')->table('quotations as q')
            ->join('quotation_items as qi', 'qi.quotation_id', '=', 'q.id')
            ->join('quotation_request_items as qri', 'qri.id', '=', 'qi.quotation_request_item_id')
            ->join('quotation_requests as qr', 'qr.id', '=', 'qri.quotation_request_id')
            ->where('q.id', $quotationId)
            ->selectRaw($select)
            ->first();

        if ($row === null) {
            return null;
        }

        $ctx = [
            'code' => $this->docNoForBizDocId((string) ($row->biz_doc_id_qr ?? '')),
            'request_code' => trim((string) ($row->request_code ?? '')),
        ];

        if ($withPersonInCharge) {
            $ctx['person_in_charge_user_id'] = (int) ($row->person_in_charge_user_id ?? 0);
            $ctx['created_by_user_id'] = (int) ($row->created_by_user_id ?? 0);
        }

        return $ctx;
    }

    /**
     * @return list<int> quotation_item ids awaiting supplier action
     */
    public function findRespondableItemIds(int $quotationId): array
    {
        return DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_PENDING_RESPONSE,
                QuotationStatus::SLUG_RETURNED,
            ]))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function applySupplierResponses(
        int $quotationId,
        array $items,
        int $responderId,
        string $currencyCode,
        ?float $currencyRate = null,
        array $header = [],
    ): void {
        $now = now();
        $normalizedCode = strtoupper(trim($currencyCode));
        $isForeign = self::isForeignCurrencyCode($normalizedCode);
        $storedCurrencyRate = self::resolveBravoExchangeRate($normalizedCode, $currencyRate);

        $rowIdsQrByItemId = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->pluck('row_id_qr', 'id')
            ->all();

        foreach ($items as $item) {
            $itemId = (int) ($item['id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }

            $isNoQuote = ($item['response_type'] ?? '') === 'no_quote';
            $pricing = $isNoQuote ? null : self::computeRespondItemAmounts($item);

            $update = [
                'status_id' => QuotationStatus::idOf(
                    $isNoQuote ? QuotationStatus::SLUG_NO_QUOTE : QuotationStatus::SLUG_RESPONDED
                ),
                'updated_at' => $now,
            ];

            if ($isNoQuote) {
                $update['lead_time_days'] = null;
                $update['origin'] = null;
                $update['manufacturer'] = null;
                $update['invoice_item_name'] = null;
                $update['quote_valid_until'] = null;
                $update['supplier_unit'] = null;
            } else {
                $update['lead_time_days'] = $item['lead_time_days'] ?? null;
                $origin = strtoupper(trim((string) ($item['origin'] ?? '')));
                $update['origin'] = $origin !== '' ? $origin : null;
                $manufacturer = trim((string) ($item['manufacturer'] ?? ''));
                $update['manufacturer'] = $manufacturer !== '' ? $manufacturer : null;
                $update['quote_valid_until'] = $item['quote_valid_until'] ?? null;
                $supplierUnit = trim((string) ($item['unit'] ?? ''));
                $update['supplier_unit'] = $supplierUnit !== '' ? $supplierUnit : null;
                $invoiceItemName = trim((string) ($item['invoice_item_name'] ?? ''));
                $update['invoice_item_name'] = $invoiceItemName !== '' ? $invoiceItemName : null;
            }

            DB::connection('procurement')->table('quotation_items')
                ->where('id', $itemId)
                ->where('quotation_id', $quotationId)
                ->whereIn('status_id', QuotationStatus::idsOf([
                    QuotationStatus::SLUG_PENDING_RESPONSE,
                    QuotationStatus::SLUG_RETURNED,
                ]))
                ->update($update);

            $rowIdQr = self::normalizeRowIdQr($rowIdsQrByItemId[$itemId] ?? null);
            if ($rowIdQr !== '') {
                if ($isNoQuote) {
                    $reason = trim((string) ($item['no_quote_reason'] ?? ''));
                    $this->updateBizDocDetailByRowId($rowIdQr, ['Remark' => $reason]);
                } else {
                    $this->syncBizDocDetailSupplierQuote(
                        $rowIdQr,
                        $item,
                        $pricing,
                        $isForeign,
                        $storedCurrencyRate
                    );
                }
            }
        }

        $bizDocId = trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
        $this->resyncQuotationBravoDetailVndAmounts($quotationId, $isForeign, $storedCurrencyRate);

        if ($bizDocId !== '') {
            // Totals phải gồm mọi dòng đã quote (kể cả partial trước đó), không chỉ payload lần này.
            $documentTotals = $this->computeDocumentTotalsFromAnsweredLines(
                $quotationId,
                $isForeign,
                $storedCurrencyRate,
            );
            $this->updateBizDocById($bizDocId, array_merge([
                'CurrencyCode' => $normalizedCode,
                'ExchangeRate' => $storedCurrencyRate,
            ], self::mapSupplierHeaderToBravoFields($header), self::mapRespondDocumentTotalsToBravoFields($documentTotals, $isForeign)));
        }

        DB::connection('procurement')->table('quotations')
            ->where('id', $quotationId)
            ->update([
                'responder' => $responderId,
                'payment_terms_note' => trim((string) ($header['payment_terms_note'] ?? '')) ?: null,
                'updated_at' => $now,
            ]);
    }

    public function unlockQuotationsByRequestIds(array $requestIds): void
    {
        unset($requestIds);
    }

    /**
     * @param  array<int, string>  $itemReasonById  quotation_item_id => return_reason
     */
    public function markItemsReturned(int $quotationId, array $itemReasonById): void
    {
        if ($itemReasonById === []) {
            return;
        }

        $now = now();

        foreach ($itemReasonById as $itemId => $reason) {
            $id = (int) $itemId;
            $r = trim((string) $reason);
            if ($id < 1 || $r === '') {
                continue;
            }
            $rowIdQr = self::normalizeRowIdQr(
                DB::connection('procurement')->table('quotation_items')->where('id', $id)->value('row_id_qr')
            );
            if ($rowIdQr !== '') {
                $this->updateBizDocDetailByRowId($rowIdQr, ['Remark' => $r]);
            }

            DB::connection('procurement')->table('quotation_items')
                ->where('quotation_id', $quotationId)
                ->where('id', $id)
                ->whereIn('status_id', QuotationStatus::idsOf([
                    QuotationStatus::SLUG_RESPONDED,
                    QuotationStatus::SLUG_NO_QUOTE,
                ]))
                ->update([
                    'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_RETURNED),
                    'updated_at' => $now,
                ]);
        }

        $returnedId = QuotationStatus::idOf(QuotationStatus::SLUG_RETURNED);
        $this->updateQuotationStatusById($quotationId, $returnedId);
    }

    public function cancelQuotationItemsByIds(int $quotationId, array $itemIds, string $cancelReason): int
    {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $reason = trim($cancelReason);
        $now = now();

        $rows = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('id', $itemIds)
            ->whereNotIn('status_id', [$cancelledId])
            ->get(['id', 'row_id_qr']);

        foreach ($rows as $row) {
            $rowIdQr = self::normalizeRowIdQr($row->row_id_qr ?? null);
            if ($rowIdQr !== '' && $reason !== '') {
                $this->updateBizDocDetailByRowId($rowIdQr, ['Remark' => $reason]);
            }
        }

        if ($rows->isEmpty()) {
            return 0;
        }

        return DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereIn('id', $rows->pluck('id')->all())
            ->update([
                'status_id' => $cancelledId,
                'updated_at' => $now,
            ]);
    }

    public function cancelItemsByRequestItemId(int $requestItemId): void
    {
        $cancelledItemId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);

        DB::connection('procurement')->table('quotation_items')
            ->where('quotation_request_item_id', $requestItemId)
            ->whereNotIn('status_id', [$cancelledItemId])
            ->update([
                'status_id' => $cancelledItemId,
                'updated_at' => now(),
            ]);
    }

    public function cancelQuotationIfNoActiveItems(int $quotationId): void
    {
        $cancelledItemId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);

        $hasActive = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereNotIn('status_id', [$cancelledItemId])
            ->exists();

        if (! $hasActive) {
            $this->updateQuotationStatusById(
                $quotationId,
                QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
            );
        }
    }

    public function cancelQuotationWithItems(int $quotationId, string $cancelReason): void
    {
        $cancelledId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $now = now();
        $reason = trim($cancelReason);

        DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereNotIn('status_id', [$cancelledId])
            ->update([
                'status_id' => $cancelledId,
                'updated_at' => $now,
            ]);

        $bizDocId = trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
        if ($bizDocId !== '' && $reason !== '') {
            $this->updateBizDocById($bizDocId, ['Description' => $reason]);
        }

        $this->updateQuotationStatusById($quotationId, $cancelledId);
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function completeByRequestId(int $requestId): void
    {
        $now = now();

        $cancelledQuotationId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $completedQuotationId = QuotationStatus::idOf(QuotationStatus::SLUG_COMPLETED);
        $cancelledItemId = QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED);
        $completedItemId = QuotationStatus::idOf(QuotationStatus::SLUG_COMPLETED);

        DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->whereNotIn('status_id', [$cancelledQuotationId])
            ->update([
                'status_id' => $completedQuotationId,
                'updated_at' => $now,
            ]);

        $this->syncBizDocDocStatusForQuotationsOnRequestIds([$requestId], $completedQuotationId);

        DB::connection('procurement')->table('quotation_items')
            ->whereIn('quotation_id', function ($q) use ($requestId): void {
                $q->select('id')->from('quotations')->where('quotation_request_id', $requestId);
            })
            ->whereNotIn('status_id', [$cancelledItemId])
            ->update([
                'status_id' => $completedItemId,
                'updated_at' => $now,
            ]);
    }

    public function findRequestIdByQuotationId(int $quotationId): ?int
    {
        $requestId = DB::connection('procurement')->table('quotations')
            ->where('id', $quotationId)
            ->value('quotation_request_id');

        if ($requestId !== null) {
            return (int) $requestId;
        }

        $requestId = DB::connection('procurement')->table('quotation_items')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->where('quotation_items.quotation_id', $quotationId)
            ->value('quotation_request_items.quotation_request_id');

        return $requestId !== null ? (int) $requestId : null;
    }

    public function countDraftQuotationsForRequest(int $requestId): int
    {
        return (int) DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT))
            ->count();
    }

    /**
     * Cập nhật status của các quotation thuộc request_ids cho trước.
     * Dùng khi gửi yêu cầu báo giá: draft → pending_response.
     *
     * @param  array<int, int>  $requestIds
     */
    /**
     * @deprecated Use bulkSendQuotationsByRequestIds for send flow.
     */
    public function bulkUpdateStatusByRequestIds(
        array $requestIds,
        string $fromStatus,
        string $toStatus,
        ?string $quoteDate = null,
    ): void {
        $this->bulkSendQuotationsByRequestIds($requestIds, $fromStatus, $toStatus, $quoteDate);
    }

    /**
     * Kiểm tra nhà cung cấp có quyền xem items của quotation_request này không.
     */
    public function supplierHasAccessToRequest(int $quotationRequestId, int $customerId): bool
    {
        $bizDocIds = $this->bizDocIdsForCustomerId($customerId);
        if ($bizDocIds === []) {
            return false;
        }

        return DB::connection('procurement')->table('quotations')
            ->join('quotation_items', 'quotation_items.quotation_id', '=', 'quotations.id')
            ->join('quotation_request_items', 'quotation_request_items.id', '=', 'quotation_items.quotation_request_item_id')
            ->where('quotation_request_items.quotation_request_id', $quotationRequestId)
            ->whereIn('quotations.biz_doc_id_qr', $bizDocIds)
            ->where('quotations.status_id', '!=', QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeQuotationInsertRow(array $row): array
    {
        if (isset($row['status']) && ! isset($row['status_id'])) {
            $row['status_id'] = QuotationStatus::idOf((string) $row['status']);
            unset($row['status']);
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeQuotationItemInsertRow(array $row): array
    {
        if (isset($row['status']) && ! isset($row['status_id'])) {
            $row['status_id'] = QuotationStatus::idOf((string) $row['status']);
            unset($row['status']);
        }

        if (array_key_exists('row_id_qr', $row)) {
            $row['row_id_qr'] = self::normalizeRowIdQr($row['row_id_qr']);
            if ($row['row_id_qr'] === '') {
                throw new \InvalidArgumentException('row_id_qr is required for quotation_items');
            }
        }

        return $row;
    }

    public static function normalizeRowIdQr(mixed $raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }

        if (is_array($raw)) {
            foreach ($raw as $id) {
                $normalized = self::normalizeRowIdQr($id);
                if ($normalized !== '') {
                    return $normalized;
                }
            }

            return '';
        }

        if (! is_string($raw) && ! is_numeric($raw)) {
            return '';
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return self::normalizeRowIdQr($decoded);
        }

        return strlen($trimmed) > 64 ? substr($trimmed, 0, 64) : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{
     *   moq: ?float,
     *   unit_price_before_tax: float,
     *   vat_rate: float,
     *   unit_price_after_tax: float,
     *   tax_amount: float,
     *   total_amount: float,
     * }
     */
    private static function computeRespondItemAmounts(array $item): array
    {
        $qty = self::nullableRespondMoq($item['moq'] ?? null);
        $qtyForCalc = $qty ?? 0.0;

        $before = self::nullableRespondFloat($item['unit_price_before_tax'] ?? null);
        $vat = self::nullableRespondFloat($item['vat_rate'] ?? null);
        $after = self::nullableRespondFloat($item['unit_price_after_tax'] ?? null);

        $before = $before ?? 0.0;
        $vatForCalc = $vat !== null ? QuoteManagementRule::clampVatRate($vat) : 0.0;

        if ($after === null || $after <= 0) {
            $after = $before > 0
                ? round($before * (1 + $vatForCalc / 100), 4)
                : 0.0;
        }

        $taxAmount = $qtyForCalc > 0 && $before > 0
            ? round($qtyForCalc * $before * $vatForCalc / 100, 2)
            : 0.0;

        $totalAmount = $qtyForCalc > 0 && $after > 0
            ? round($qtyForCalc * $after, 2)
            : 0.0;

        return [
            'moq' => $qty,
            'unit_price_before_tax' => $before,
            'vat_rate' => $vat !== null ? $vatForCalc : null,
            'unit_price_after_tax' => $after,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
        ];
    }

    private static function nullableRespondMoq(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $qty = (float) $value;

        return $qty > 0 ? $qty : null;
    }

    private static function nullableRespondFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    private static function isForeignCurrencyCode(string $currencyCode): bool
    {
        $code = strtoupper(trim($currencyCode));

        return $code !== '' && $code !== 'VND';
    }

    private static function resolveBravoExchangeRate(string $currencyCode, ?float $currencyRate): float
    {
        return self::resolveRespondCurrencyRate($currencyCode, $currencyRate);
    }

    private static function resolveRespondCurrencyRate(string $currencyCode, ?float $currencyRate): float
    {
        if ($currencyRate !== null && $currencyRate > 0) {
            return $currencyRate;
        }

        return app(CurrencyRepository::class)->buyingRateForCode($currencyCode);
    }

    /**
     * @return array{
     *   subtotal_foreign: float,
     *   subtotal_vnd: float,
     *   vat_foreign: float,
     *   vat_vnd: float,
     *   grand_total_foreign: float,
     *   grand_total_vnd: float,
     * }
     */
    private function computeDocumentTotalsFromAnsweredLines(
        int $quotationId,
        bool $isForeign,
        float $exchangeRate,
    ): array {
        $rowIds = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_RESPONDED))
            ->pluck('row_id_qr')
            ->map(static fn ($raw) => self::normalizeRowIdQr($raw))
            ->filter(static fn (string $id) => $id !== '')
            ->unique()
            ->values()
            ->all();

        $subtotalForeign = 0.0;
        $vatForeign = 0.0;
        $subtotalVnd = 0.0;
        $vatVnd = 0.0;

        if ($rowIds !== []) {
            $placeholders = implode(',', array_fill(0, count($rowIds), '?'));
            $details = DB::connection(self::BRAVO_CONNECTION)
                ->table('B30BizDocDetail')
                ->whereRaw('CONVERT(VARCHAR(64), RowId) IN ('.$placeholders.')', $rowIds)
                ->select(['OriginalAmount9', 'OriginalAmount3', 'Amount9', 'Amount3'])
                ->get();

            foreach ($details as $detail) {
                $lineSub = $detail->OriginalAmount9 !== null ? (float) $detail->OriginalAmount9 : 0.0;
                $lineVat = $detail->OriginalAmount3 !== null ? (float) $detail->OriginalAmount3 : 0.0;
                $subtotalForeign += $lineSub;
                $vatForeign += $lineVat;

                if ($isForeign) {
                    $subtotalVnd += $detail->Amount9 !== null
                        ? (float) $detail->Amount9
                        : ($exchangeRate > 0 ? round($lineSub * $exchangeRate, 2) : 0.0);
                    $vatVnd += $detail->Amount3 !== null
                        ? (float) $detail->Amount3
                        : ($exchangeRate > 0 ? round($lineVat * $exchangeRate, 2) : 0.0);
                } else {
                    $subtotalVnd += $lineSub;
                    $vatVnd += $lineVat;
                }
            }
        }

        $subtotalForeign = round($subtotalForeign, 2);
        $vatForeign = round($vatForeign, 2);
        $subtotalVnd = round($subtotalVnd, 2);
        $vatVnd = round($vatVnd, 2);

        return [
            'subtotal_foreign' => $subtotalForeign,
            'subtotal_vnd' => $subtotalVnd,
            'vat_foreign' => $vatForeign,
            'vat_vnd' => $vatVnd,
            'grand_total_foreign' => round($subtotalForeign + $vatForeign, 2),
            'grand_total_vnd' => round($subtotalVnd + $vatVnd, 2),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{
     *   subtotal_foreign: float,
     *   subtotal_vnd: float,
     *   vat_foreign: float,
     *   vat_vnd: float,
     *   grand_total_foreign: float,
     *   grand_total_vnd: float,
     * }
     */
    private static function computeRespondDocumentTotals(array $items, bool $isForeign, float $exchangeRate): array
    {
        $subtotalForeign = 0.0;
        $vatForeign = 0.0;
        $subtotalVnd = 0.0;
        $vatVnd = 0.0;

        foreach ($items as $item) {
            if (($item['response_type'] ?? '') === 'no_quote') {
                continue;
            }

            $pricing = self::computeRespondItemAmounts($item);
            $qty = $pricing['moq'] ?? 0.0;
            $before = $pricing['unit_price_before_tax'];
            $lineSubtotal = $qty > 0 && $before > 0 ? round($qty * $before, 2) : 0.0;
            $lineTax = (float) $pricing['tax_amount'];

            $subtotalForeign += $lineSubtotal;
            $vatForeign += $lineTax;

            ['amount9' => $lineSubtotalVnd, 'amount3' => $lineTaxVnd] = self::resolveBravoVndAmounts(
                $lineSubtotal > 0 ? $lineSubtotal : null,
                $lineTax > 0 ? $lineTax : null,
                $isForeign,
                $exchangeRate
            );
            $subtotalVnd += (float) ($lineSubtotalVnd ?? 0);
            $vatVnd += (float) ($lineTaxVnd ?? 0);
        }

        $subtotalForeign = round($subtotalForeign, 2);
        $vatForeign = round($vatForeign, 2);
        $subtotalVnd = round($subtotalVnd, 2);
        $vatVnd = round($vatVnd, 2);

        return [
            'subtotal_foreign' => $subtotalForeign,
            'subtotal_vnd' => $subtotalVnd,
            'vat_foreign' => $vatForeign,
            'vat_vnd' => $vatVnd,
            'grand_total_foreign' => round($subtotalForeign + $vatForeign, 2),
            'grand_total_vnd' => round($subtotalVnd + $vatVnd, 2),
        ];
    }

    /**
     * @param  array{
     *   subtotal_foreign: float,
     *   subtotal_vnd: float,
     *   vat_foreign: float,
     *   vat_vnd: float,
     *   grand_total_foreign: float,
     *   grand_total_vnd: float,
     * }  $totals
     * @return array<string, float>
     */
    private static function mapRespondDocumentTotalsToBravoFields(array $totals, bool $isForeign): array
    {
        if ($isForeign) {
            return [
                'TotalOriginalAmount0' => $totals['subtotal_foreign'],
                'TotalAmount0' => $totals['subtotal_vnd'],
                'TotalOriginalAmount3' => $totals['vat_foreign'],
                'TotalAmount3' => $totals['vat_vnd'],
                'TotalOriginalAmount' => $totals['grand_total_foreign'],
                'TotalAmount' => $totals['grand_total_vnd'],
            ];
        }

        return [
            'TotalAmount0' => $totals['subtotal_vnd'],
            'TotalOriginalAmount0' => $totals['subtotal_vnd'],
            'TotalAmount3' => $totals['vat_vnd'],
            'TotalOriginalAmount3' => $totals['vat_vnd'],
            'TotalAmount' => $totals['grand_total_vnd'],
            'TotalOriginalAmount' => $totals['grand_total_vnd'],
        ];
    }

    /** Bravo only takes payment terms from its own list, so terms the supplier typed go at the end of the description. */
    public static function descriptionWithPaymentNote(string $description, ?string $note): string
    {
        $description = trim($description);
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) $note));
        if ($note === '') {
            return $description;
        }

        return ($description === '' ? '' : $description.' | ').'Thanh toán: '.$note;
    }

    /** PMSX shows the typed terms in their own field, and the supplier's next reply would otherwise add them twice. */
    public static function descriptionWithoutPaymentNote(string $description, ?string $note): string
    {
        $description = trim($description);
        $suffix = self::descriptionWithPaymentNote('', $note);
        if ($suffix === '' || $description === $suffix) {
            return $suffix === '' ? $description : '';
        }

        return str_ends_with($description, ' | '.$suffix) ? substr($description, 0, -strlen(' | '.$suffix)) : $description;
    }

    private static function mapSupplierHeaderToBravoFields(array $header): array
    {
        $fields = [];

        if (array_key_exists('description', $header)) {
            $fields['Description'] = self::descriptionWithPaymentNote((string) $header['description'], $header['payment_terms_note'] ?? null);
        }
        if (array_key_exists('payment_terms_code', $header)) {
            $fields['PaymentTermsCode'] = trim((string) $header['payment_terms_code']);
        }
        if (array_key_exists('ship_via_code', $header)) {
            $fields['ShipViaCode'] = trim((string) $header['ship_via_code']);
        }
        if (array_key_exists('freight_terms_code', $header)) {
            $fields['FreightTermsCode'] = trim((string) $header['freight_terms_code']);
        }
        if (array_key_exists('fob_point_code', $header)) {
            $fields['FobPointCode'] = trim((string) $header['fob_point_code']);
        }
        if (array_key_exists('port_of_loading', $header)) {
            $fields['PortOfLoading'] = trim((string) $header['port_of_loading']);
        }

        return $fields;
    }

    public function companyCodeForBizDocId(?string $bizDocId): string
    {
        $bizDocId = trim((string) $bizDocId);
        if ($bizDocId === '') {
            return '';
        }

        return trim((string) ($this->mapBizDocFields([$bizDocId])[$bizDocId]['company_code'] ?? ''));
    }

    /** @return list<string> */
    public function bizDocIdsForCustomerId(int $customerId): array
    {
        if ($customerId <= 0) {
            return [];
        }

        return DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('B30BizDoc.CustomerId', $customerId)
            ->where('B30BizDoc.DocCode', self::BRAVO_QR_DOC_CODE)
            ->selectRaw('CAST(B30BizDoc.BizDocId AS NVARCHAR(64)) AS biz_doc_id')
            ->pluck('biz_doc_id')
            ->map(static fn ($id) => trim((string) $id))
            ->filter()
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function bizDocIdsForCompanyCode(string $companyCode): array
    {
        $companyCode = trim($companyCode);
        if ($companyCode === '') {
            return [];
        }

        $customerId = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.Code', $companyCode)
            ->where('B20Customer.IsGroup', 0)
            ->value('B20Customer.Id');

        if ($customerId === null) {
            return [];
        }

        return $this->bizDocIdsForCustomerId((int) $customerId);
    }

    /**
     * @param  list<string|null>  $bizDocIds
     * @return array<string, array{
     *   customer_id: int,
     *   company_code: string,
     *   doc_no: string,
     *   quote_date: ?string,
     *   currency_code: ?string,
     *   currency_rate: ?float,
     *   description: ?string,
     *   payment_terms_code: ?string,
     *   ship_via_code: ?string,
     *   freight_terms_code: ?string,
     *   fob_point_code: ?string,
     *   port_of_loading: ?string,
     * }>
     */
    public function mapBizDocFields(array $bizDocIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $bizDocIds
        ), static fn ($id) => $id !== '')));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc AS doc WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Customer AS cust WITH (NOLOCK)'), 'doc.CustomerId', '=', 'cust.Id')
            ->whereRaw('CAST(doc.BizDocId AS NVARCHAR(64)) IN ('.$placeholders.')', $ids)
            ->where('doc.DocCode', self::BRAVO_QR_DOC_CODE)
            ->get([
                DB::raw('CAST(doc.BizDocId AS NVARCHAR(64)) AS biz_doc_id_qr'),
                'doc.CustomerId AS customer_id',
                'doc.DocNo AS doc_no',
                'doc.DocDate AS quote_date',
                'doc.CurrencyCode AS currency_code',
                'doc.ExchangeRate AS currency_rate',
                'doc.Description AS description',
                'doc.PaymentTermsCode AS payment_terms_code',
                'doc.ShipViaCode AS ship_via_code',
                'doc.FreightTermsCode AS freight_terms_code',
                'doc.FobPointCode AS fob_point_code',
                'doc.PortOfLoading AS port_of_loading',
                'doc.TotalAmount0 AS total_amount0',
                'doc.TotalAmount3 AS total_amount3',
                'doc.TotalAmount AS total_amount',
                'doc.TotalOriginalAmount0 AS total_original_amount0',
                'doc.TotalOriginalAmount3 AS total_original_amount3',
                'doc.TotalOriginalAmount AS total_original_amount',
                DB::raw('RTRIM(cust.Code) AS company_code'),
            ]);

        $map = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            if ($bizDocId === '') {
                continue;
            }
            $map[$bizDocId] = [
                'customer_id' => (int) ($row->customer_id ?? 0),
                'company_code' => trim((string) ($row->company_code ?? '')),
                'doc_no' => trim((string) ($row->doc_no ?? '')),
                'quote_date' => $row->quote_date !== null ? (string) $row->quote_date : null,
                'currency_code' => $row->currency_code !== null ? trim((string) $row->currency_code) : null,
                'currency_rate' => $row->currency_rate !== null ? (float) $row->currency_rate : null,
                'description' => trim((string) ($row->description ?? '')),
                'payment_terms_code' => trim((string) ($row->payment_terms_code ?? '')),
                'ship_via_code' => trim((string) ($row->ship_via_code ?? '')),
                'freight_terms_code' => trim((string) ($row->freight_terms_code ?? '')),
                'fob_point_code' => trim((string) ($row->fob_point_code ?? '')),
                'port_of_loading' => trim((string) ($row->port_of_loading ?? '')),
                'total_amount0' => $row->total_amount0 !== null ? (float) $row->total_amount0 : null,
                'total_amount3' => $row->total_amount3 !== null ? (float) $row->total_amount3 : null,
                'total_amount' => $row->total_amount !== null ? (float) $row->total_amount : null,
                'total_original_amount0' => $row->total_original_amount0 !== null ? (float) $row->total_original_amount0 : null,
                'total_original_amount3' => $row->total_original_amount3 !== null ? (float) $row->total_original_amount3 : null,
                'total_original_amount' => $row->total_original_amount !== null ? (float) $row->total_original_amount : null,
            ];
        }

        return $map;
    }

    /**
     * Payment terms the supplier typed. Bravo has no field for them; it only gets a copy in the description.
     *
     * @param  list<string>  $bizDocIds
     * @return array<string, string>
     */
    public function paymentTermsNotes(array $bizDocIds): array
    {
        return DB::connection('procurement')->table('quotations')
            ->whereIn('biz_doc_id_qr', $bizDocIds)
            ->whereNotNull('payment_terms_note')
            ->pluck('payment_terms_note', 'biz_doc_id_qr')
            ->all();
    }

    /** @param  array<string, mixed>  $fields */
    private static function bravoFieldsWithoutNulls(array $fields): array
    {
        return array_filter($fields, static fn ($value) => $value !== null);
    }

    /** @param  array<string, mixed>  $fields */
    public function updateBizDocById(string $bizDocId, array $fields): void
    {
        $bizDocId = trim($bizDocId);
        $fields = self::bravoFieldsWithoutNulls($fields);
        if ($bizDocId === '' || $fields === []) {
            return;
        }

        DB::connection(self::BRAVO_CONNECTION)
            ->table('B30BizDoc')
            ->whereRaw('CAST(BizDocId AS NVARCHAR(64)) = ?', [$bizDocId])
            ->update($fields);
    }

    /** @param  array<string, mixed>  $fields */
    private function updateBizDocDetailByRowId(string $rowIdQr, array $fields): void
    {
        $rowIdQr = trim($rowIdQr);
        $fields = self::bravoFieldsWithoutNulls($fields);
        if ($rowIdQr === '' || $fields === []) {
            return;
        }

        DB::connection(self::BRAVO_CONNECTION)
            ->table('B30BizDocDetail')
            ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
            ->update($fields);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>|null  $pricing
     */
    public function syncBizDocDetailSupplierQuote(
        string $rowIdQr,
        array $item,
        ?array $pricing,
        bool $isForeign = false,
        ?float $exchangeRate = null,
    ): void {
        $rowIdQr = trim($rowIdQr);
        if ($rowIdQr === '') {
            return;
        }

        $pricing ??= self::computeRespondItemAmounts($item);
        $taxCode = trim((string) ($item['tax_code'] ?? ''));
        $qty = $pricing['moq'];
        $before = $pricing['unit_price_before_tax'];
        $originalAmount9 = $qty !== null && $before > 0
            ? round($qty * $before, 2)
            : null;
        $originalAmount3 = $pricing['tax_amount'] > 0
            ? round($pricing['tax_amount'], 2)
            : null;
        ['amount9' => $amount9, 'amount3' => $amount3] = self::resolveBravoVndAmounts(
            $originalAmount9,
            $originalAmount3,
            $isForeign,
            $exchangeRate ?? 0.0
        );
        $specification = isset($item['specification']) ? trim((string) $item['specification']) : null;
        $remark = trim((string) ($item['remark'] ?? ''));

        $this->updateBizDocDetailByRowId($rowIdQr, [
            'TaxCode' => $taxCode !== '' ? $taxCode : null,
            'Quantity9' => $qty,
            'OriginalUnitCost' => $before > 0 ? $before : null,
            'OriginalAmount9' => $originalAmount9,
            'OriginalAmount3' => $originalAmount3,
            'Amount9' => $amount9,
            'Amount3' => $amount3,
            'Specifications' => $specification !== '' ? $specification : null,
            'Remark' => $remark,
        ]);
    }

    /**
     * Đồng bộ lại Amount9/Amount3 (VND) cho mọi dòng đã báo giá khi đổi loại tiền / tỷ giá.
     * Các dòng không thuộc payload phản hồi (vd. đã báo giá, chưa bị trả lại) vẫn cần cập nhật.
     */
    private function resyncQuotationBravoDetailVndAmounts(int $quotationId, bool $isForeign, float $exchangeRate): void
    {
        $rowIdsList = DB::connection('procurement')->table('quotation_items')
            ->where('quotation_id', $quotationId)
            ->whereNotIn('status_id', QuotationStatus::idsOf([
                QuotationStatus::SLUG_NO_QUOTE,
                QuotationStatus::SLUG_CANCELLED,
            ]))
            ->pluck('row_id_qr');

        foreach ($rowIdsList as $rowIdsQrRaw) {
            $rowIdQr = self::normalizeRowIdQr($rowIdsQrRaw);
            if ($rowIdQr !== '') {
                $this->resyncBizDocDetailVndAmounts($rowIdQr, $isForeign, $exchangeRate);
            }
        }
    }

    private function resyncBizDocDetailVndAmounts(string $rowIdQr, bool $isForeign, float $exchangeRate): void
    {
        $rowIdQr = trim($rowIdQr);
        if ($rowIdQr === '') {
            return;
        }

        $row = DB::connection(self::BRAVO_CONNECTION)
            ->table('B30BizDocDetail')
            ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
            ->select(['Quantity9', 'OriginalAmount9', 'OriginalAmount3'])
            ->first();

        if ($row === null || $row->Quantity9 === null || (float) $row->Quantity9 <= 0) {
            return;
        }

        $originalAmount9 = $row->OriginalAmount9 !== null ? (float) $row->OriginalAmount9 : null;
        $originalAmount3 = $row->OriginalAmount3 !== null ? (float) $row->OriginalAmount3 : null;
        if ($originalAmount9 === null && $originalAmount3 === null) {
            return;
        }

        ['amount9' => $amount9, 'amount3' => $amount3] = self::resolveBravoVndAmounts(
            $originalAmount9,
            $originalAmount3,
            $isForeign,
            $exchangeRate
        );

        $this->updateBizDocDetailByRowId($rowIdQr, [
            'Amount9' => $amount9,
            'Amount3' => $amount3,
        ]);
    }

    /**
     * @return array{amount9: ?float, amount3: ?float}
     */
    private static function resolveBravoVndAmounts(
        ?float $originalAmount9,
        ?float $originalAmount3,
        bool $isForeign,
        float $exchangeRate,
    ): array {
        $amount9 = $originalAmount9;
        $amount3 = $originalAmount3;

        if ($isForeign && $exchangeRate > 0) {
            $amount9 = $originalAmount9 !== null
                ? round($originalAmount9 * $exchangeRate, 2)
                : null;
            $amount3 = $originalAmount3 !== null
                ? round($originalAmount3 * $exchangeRate, 2)
                : null;
        }

        return ['amount9' => $amount9, 'amount3' => $amount3];
    }

    /**
     * @return array{map: array<string, array{exchange_rate: ?float, is_foreign: bool}>, biz_doc_id_qr: string, currency_code: string}
     */
    public function currencyContextForQuotation(int $quotationId): array
    {
        $bizDocIdQr = trim((string) (DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr') ?? ''));
        if ($bizDocIdQr === '') {
            return ['map' => [], 'biz_doc_id_qr' => '', 'currency_code' => 'VND'];
        }

        $biz = $this->mapBizDocFields([$bizDocIdQr])[$bizDocIdQr] ?? [];
        $code = strtoupper(trim((string) ($biz['currency_code'] ?? 'VND')));
        $isForeign = $code !== '' && $code !== 'VND';
        $rate = $isForeign ? (float) ($biz['currency_rate'] ?? 0) : null;

        return [
            'map' => [
                $bizDocIdQr => [
                    'exchange_rate' => $rate !== null && $rate > 0 ? $rate : null,
                    'is_foreign' => $isForeign,
                ],
            ],
            'biz_doc_id_qr' => $bizDocIdQr,
            'currency_code' => $isForeign ? $code : 'VND',
        ];
    }

    public function syncBizDocDocStatus(string $bizDocId, int $quotationStatusId): void
    {
        $bizDocId = trim($bizDocId);
        if ($bizDocId === '') {
            return;
        }

        $docStatus = QuotationStatus::bravoDocStatusForId($quotationStatusId);
        if ($docStatus === null) {
            return;
        }

        $this->updateBizDocById($bizDocId, ['DocStatus' => $docStatus]);
    }

    public function syncBizDocDocStatusForQuotation(int $quotationId, int $quotationStatusId): void
    {
        $this->syncBizDocDocStatus($this->bizDocIdQrForQuotation($quotationId), $quotationStatusId);
    }

    /**
     * @param  list<int>  $quotationIds
     */
    public function syncBizDocDocStatusForQuotationIds(array $quotationIds): void
    {
        if ($quotationIds === []) {
            return;
        }

        $rows = DB::connection('procurement')->table('quotations')
            ->whereIn('id', $quotationIds)
            ->select(['biz_doc_id_qr', 'status_id'])
            ->get();

        foreach ($rows as $row) {
            $this->syncBizDocDocStatus(
                (string) ($row->biz_doc_id_qr ?? ''),
                (int) $row->status_id,
            );
        }
    }

    /**
     * @param  array<int, int>  $requestIds
     */
    public function syncBizDocDocStatusForQuotationsOnRequestIds(array $requestIds, int $statusId): void
    {
        if ($requestIds === []) {
            return;
        }

        $bizDocIds = DB::connection('procurement')->table('quotations')
            ->whereIn('quotation_request_id', $requestIds)
            ->where('status_id', $statusId)
            ->pluck('biz_doc_id_qr');

        foreach ($bizDocIds as $bizDocId) {
            $this->syncBizDocDocStatus((string) $bizDocId, $statusId);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function enrichQuotationRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $bizMap = $this->mapBizDocFields(array_map(
            static fn (array $row) => (string) ($row['biz_doc_id_qr'] ?? ''),
            $rows
        ));
        $paymentNotes = $this->paymentTermsNotes(array_keys($bizMap));
        $userIds = [];
        foreach ($rows as $row) {
            $userIds[] = (int) ($row['person_in_charge_user_id'] ?? 0);
            $userIds[] = (int) ($row['responder'] ?? 0);
        }
        $usernames = User::usernamesByIds($userIds);

        return array_map(function (array $row) use ($bizMap, $usernames, $paymentNotes): array {
            $bizDocId = trim((string) ($row['biz_doc_id_qr'] ?? ''));
            $biz = $bizMap[$bizDocId] ?? [
                'customer_id' => 0,
                'company_code' => '',
                'doc_no' => '',
                'quote_date' => null,
                'currency_code' => null,
                'currency_rate' => null,
                'description' => '',
                'payment_terms_code' => '',
                'ship_via_code' => '',
                'freight_terms_code' => '',
                'fob_point_code' => '',
                'port_of_loading' => '',
                'total_amount0' => null,
                'total_amount3' => null,
                'total_amount' => null,
                'total_original_amount0' => null,
                'total_original_amount3' => null,
                'total_original_amount' => null,
            ];

            $docNo = (string) ($biz['doc_no'] ?? '');
            $description = self::descriptionWithoutPaymentNote((string) ($biz['description'] ?? ''), $paymentNotes[$bizDocId] ?? null);
            $statusSlug = trim((string) ($row['status'] ?? ''));
            $cancelReason = $statusSlug === QuotationStatus::SLUG_CANCELLED && $description !== ''
                ? $description
                : null;

            return array_merge($row, [
                'quotation_code' => $docNo,
                'code' => $docNo,
                'company_code' => $biz['company_code'],
                'quote_date' => $biz['quote_date'],
                'currency_code' => $biz['currency_code'],
                'currency_rate' => $biz['currency_rate'],
                'description' => $description,
                'cancel_reason' => $cancelReason,
                'payment_terms_code' => $biz['payment_terms_code'] ?? '',
                'payment_terms_note' => $paymentNotes[$bizDocId] ?? null,
                'ship_via_code' => $biz['ship_via_code'] ?? '',
                'freight_terms_code' => $biz['freight_terms_code'] ?? '',
                'fob_point_code' => $biz['fob_point_code'] ?? '',
                'port_of_loading' => $biz['port_of_loading'] ?? '',
                'total_amount0' => $biz['total_amount0'],
                'total_amount3' => $biz['total_amount3'],
                'total_amount' => $biz['total_amount'],
                'total_original_amount0' => $biz['total_original_amount0'],
                'total_original_amount3' => $biz['total_original_amount3'],
                'total_original_amount' => $biz['total_original_amount'],
                'customer_id' => $biz['customer_id'] > 0 ? $biz['customer_id'] : null,
                'person_in_charge_username' => $usernames[(int) ($row['person_in_charge_user_id'] ?? 0)] ?? null,
                'responder_username' => $usernames[(int) ($row['responder'] ?? 0)] ?? null,
            ]);
        }, $rows);
    }

    private function wherePersonInChargeExists(\Illuminate\Database\Query\Builder $query): bool
    {
        $ids = \App\Models\User::allIds();
        if ($ids === []) {
            return false;
        }

        $query->where(function ($inner) use ($ids): void {
            foreach (array_chunk($ids, 2000) as $index => $chunk) {
                $inner->{$index === 0 ? 'whereIn' : 'orWhereIn'}('quotation_requests.person_in_charge_user_id', $chunk);
            }
        });

        return true;
    }

    private function orHavingUserId(\Illuminate\Database\Query\Builder $query, string $expression, string $keyword): void
    {
        $ids = User::idsByUsername('contains', $keyword);
        if ($ids === []) {
            return;
        }

        $query->orWhere(function ($inner) use ($expression, $ids): void {
            foreach (array_chunk($ids, 2000) as $index => $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $inner->{$index === 0 ? 'whereRaw' : 'orWhereRaw'}($expression.' IN ('.$placeholders.')', $chunk);
            }
        });
    }

    private function havingUserId(\Illuminate\Database\Query\Builder $query, string $expression, string $keyword): void
    {
        $ids = User::idsByUsername('contains', $keyword);
        if ($ids === []) {
            $query->havingRaw('1 = 0');

            return;
        }

        $parts = [];
        $bindings = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            $parts[] = $expression.' IN ('.implode(',', array_fill(0, count($chunk), '?')).')';
            array_push($bindings, ...$chunk);
        }
        $query->havingRaw('('.implode(' OR ', $parts).')', $bindings);
    }

    private function orderByUserId(\Illuminate\Database\Query\Builder $query, string $expression, string $direction): void
    {
        $ids = \App\Models\User::orderedIds($direction);
        if ($ids === []) {
            $query->orderByRaw($expression);

            return;
        }

        $cases = [];
        foreach ($ids as $index => $id) {
            $cases[] = 'WHEN '.$id.' THEN '.$index;
        }
        $else = $direction === 'asc' ? -1 : count($ids);
        $query->orderByRaw('CASE '.$expression.' '.implode(' ', $cases).' ELSE '.$else.' END');
    }
}
