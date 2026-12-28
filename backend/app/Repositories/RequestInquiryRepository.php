<?php

namespace App\Repositories;

use App\Models\QuotationStatus;
use App\Models\RequestInquiry;
use App\Models\RequestInquiryDetail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RequestInquiryRepository
{
    public const CONNECTION = 'bravo';

    public const DOC_CODE = 'PR';

    public const DOC_STATUS_READY = 4;

    /** Đã duyệt, chờ hoàn thiện — đầu phiếu tự lên Đã hoàn thiện khi mọi dòng đã được duyệt chọn NCC. */
    public const DOC_STATUS_APPROVED = 2;

    /** PR được gom tạo yêu cầu báo giá: 2 = Đã duyệt, chờ hoàn thiện; 4 = Đã hoàn thiện. */
    public const DOC_STATUSES_QUOTABLE = [2, 4];

    public const CHECKPOINT_CACHE_KEY = 'pr_document:b30_bizdoc:row_version';

    public const QR_CHECKPOINT_CACHE_KEY = 'pr_document:auto_qr:row_version';

    /**
     * @return list<array{
     *   id: int,
     *   biz_doc_id: string,
     *   doc_code: string,
     *   doc_status: int,
     *   doc_no: string,
     *   pur_employee_id: string,
     *   employee_id: string|null,
     *   pur_hh: int,
     *   pur_tt: int,
     *   pur_nl: int,
     *   row_version: string
     * }>
     */
    public function listPrDocsAfterRowVersion(string $afterHex, string $highHex, int $limit): array
    {
        if ($limit <= 0 || self::compareRowVersion($afterHex, $highHex) >= 0) {
            return [];
        }

        $afterLit = self::sqlBinaryLiteral($afterHex);
        $highLit = self::sqlBinaryLiteral($highHex);

        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::DOC_CODE)
            ->where(function ($q): void {
                $q->where('PurHH', 1)
                    ->orWhere('PurTT', 1)
                    ->orWhere('PurNL', 1);
            })
            ->where('IsActive', 1)
            ->whereRaw('[timestamp] > '.$afterLit)
            ->whereRaw('[timestamp] <= '.$highLit)
            ->orderByRaw('[timestamp] ASC')
            ->orderBy('Id')
            ->limit($limit)
            ->selectRaw('
                Id AS id,
                CAST(BizDocId AS NVARCHAR(64)) AS biz_doc_id,
                CAST(DocCode AS NVARCHAR(8)) AS doc_code,
                DocStatus AS doc_status,
                DocNo AS doc_no,
                CAST(PurEmployeeId AS NVARCHAR(50)) AS pur_employee_id,
                CAST(EmployeeId AS NVARCHAR(64)) AS employee_id,
                CAST(PurHH AS INT) AS pur_hh,
                CAST(PurTT AS INT) AS pur_tt,
                CAST(PurNL AS INT) AS pur_nl,
                CONVERT(varchar(16), [timestamp], 2) AS row_version
            ')
            ->get()
            ->map(fn ($row): array => $this->mapBizDocRow($row))
            ->filter(static fn (array $row): bool => $row['id'] > 0 && $row['biz_doc_id'] !== '' && $row['row_version'] !== '')
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $bizDocIds
     * @return list<array{
     *   id: int,
     *   biz_doc_id: string,
     *   doc_code: string,
     *   doc_status: int,
     *   doc_no: string,
     *   pur_employee_id: string,
     *   employee_id: string|null,
     *   pur_hh: int,
     *   pur_tt: int,
     *   pur_nl: int,
     *   row_version: string
     * }>
     */
    public function listDocsByBizDocIds(array $bizDocIds): array
    {
        $ids = array_values(array_unique(array_filter($bizDocIds, static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }

        $rows = [];
        foreach (array_chunk($ids, $this->employeeLookupChunk()) as $chunk) {
            $batch = DB::connection(self::CONNECTION)
                ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
                ->whereIn('BizDocId', $chunk)
                ->where('DocCode', self::DOC_CODE)
                ->where(function ($q): void {
                    $q->where('PurHH', 1)
                        ->orWhere('PurTT', 1)
                        ->orWhere('PurNL', 1);
                })
                ->where('IsActive', 1)
                ->selectRaw('
                    Id AS id,
                    CAST(BizDocId AS NVARCHAR(64)) AS biz_doc_id,
                    CAST(DocCode AS NVARCHAR(8)) AS doc_code,
                    DocStatus AS doc_status,
                    DocNo AS doc_no,
                    CAST(PurEmployeeId AS NVARCHAR(50)) AS pur_employee_id,
                    CAST(EmployeeId AS NVARCHAR(64)) AS employee_id,
                    CAST(PurHH AS INT) AS pur_hh,
                    CAST(PurTT AS INT) AS pur_tt,
                    CAST(PurNL AS INT) AS pur_nl,
                    CONVERT(varchar(16), [timestamp], 2) AS row_version
                ')
                ->get()
                ->map(fn ($row): array => $this->mapBizDocRow($row))
                ->filter(static fn (array $row): bool => $row['id'] > 0 && $row['biz_doc_id'] !== '')
                ->values()
                ->all();
            foreach ($batch as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public function currentRowVersion(): string
    {
        $row = DB::connection(self::CONNECTION)->selectOne(
            'SELECT CONVERT(varchar(16), @@DBTS, 2) AS rv'
        );

        return self::normalizeHex((string) ($row->rv ?? '0'));
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, string> employee id => email
     */
    public function emailsByEmployeeIds(array $employeeIds): array
    {
        $ids = array_values(array_unique(array_filter($employeeIds, static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach (array_chunk($ids, $this->employeeLookupChunk()) as $chunk) {
            $rows = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Employee WITH (NOLOCK)'))
                ->whereIn('Id', $chunk)
                ->selectRaw('CAST(Id AS NVARCHAR(64)) AS id, Email AS email')
                ->get();

            foreach ($rows as $row) {
                $id = trim((string) ($row->id ?? ''));
                $email = trim((string) ($row->email ?? ''));
                if ($id === '' || $email === '') {
                    continue;
                }
                $map[$id] = $email;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, array{username: string, name: string}> employee id => username + name
     */
    public function usernameAndNameByEmployeeIds(array $employeeIds): array
    {
        $ids = array_values(array_unique(array_filter($employeeIds, static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach (array_chunk($ids, $this->employeeLookupChunk()) as $chunk) {
            $rows = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Employee AS emp WITH (NOLOCK)'))
                ->leftJoin(DB::raw('B00UserList AS ul WITH (NOLOCK)'), function ($join): void {
                    $join->on('ul.EmployeeId', '=', 'emp.Id')
                        ->where('ul.IsGroup', '=', 0);
                })
                ->whereIn('emp.Id', $chunk)
                ->selectRaw('
                    CAST(emp.Id AS NVARCHAR(64)) AS id,
                    ul.UserName AS username,
                    emp.Name AS name,
                    ul.IsActive AS is_active
                ')
                ->get();

            foreach ($rows as $row) {
                $id = trim((string) ($row->id ?? ''));
                if ($id === '') {
                    continue;
                }

                $username = mb_strtolower(trim((string) ($row->username ?? '')));
                $name = trim((string) ($row->name ?? ''));
                $isActive = (int) ($row->is_active ?? 0) === 1;
                $candidate = [
                    'username' => $username,
                    'name' => $name,
                    'is_active' => $isActive,
                ];

                if (! isset($map[$id])) {
                    $map[$id] = $candidate;

                    continue;
                }

                $current = $map[$id];
                $currentScore = ((int) ($current['is_active'] ?? false)) * 2 + ((string) ($current['username'] ?? '') !== '' ? 1 : 0);
                $candidateScore = ((int) $isActive) * 2 + ($username !== '' ? 1 : 0);
                if ($candidateScore > $currentScore) {
                    $map[$id] = $candidate;
                }
            }
        }

        foreach ($map as $id => $row) {
            unset($row['is_active']);
            $map[$id] = [
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * @return array{is_sent_mail: bool}
     */
    public function firstOrCreate(string $bizDocId): array
    {
        $row = RequestInquiry::query()->firstOrCreate(
            ['biz_doc_id_pr' => $bizDocId],
            ['is_sent_mail' => false],
        );

        return ['is_sent_mail' => (bool) $row->is_sent_mail];
    }

    /**
     * Gọi sau khi phiếu đánh giá được duyệt cấp 2: cập nhật trạng thái dòng hàng của các phiếu PR liên quan và chuyển
     * đầu phiếu sang Đã hoàn thiện khi mọi dòng đã chọn được NCC (chỉ từ "Đã duyệt, chờ hoàn thiện").
     *
     * @param  list<string>  $rowIds  B30BizDocDetail.RowId vừa được chọn NCC
     * @return list<string> BizDocId của các phiếu vừa được chuyển sang Đã hoàn thiện
     */
    public function completeSelectedRows(array $rowIds): array
    {
        $completed = [];
        foreach ($this->bizDocIdsOfRows($rowIds) as $bizDocId) {
            $this->syncDetails($bizDocId);
            if ($this->completeHeaderIfAllSelected($bizDocId)) {
                $completed[] = $bizDocId;
            }
        }

        return $completed;
    }

    public function completeHeaderIfAllSelected(string $bizDocId): bool
    {
        if ($this->headerDocStatus($bizDocId) !== self::DOC_STATUS_APPROVED) {
            return false;
        }
        $rowIds = $this->activeRowIds($bizDocId);
        if ($rowIds === [] || array_diff_key(array_flip($rowIds), $this->selectedQuotesByRowId($rowIds)) !== []) {
            return false;
        }

        // Status 4 makes the 5s scan mail "PR ready to process"; this PR is already done, so mark it before the update.
        $this->firstOrCreate($bizDocId);
        $this->markSent($bizDocId);

        // CAS on the expected status so a header someone moved meanwhile (locked, cancelled…) is left alone.
        return DB::connection(self::CONNECTION)->table('B30BizDoc')
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$bizDocId])
            ->where('DocCode', self::DOC_CODE)
            ->where('DocStatus', self::DOC_STATUS_APPROVED)
            ->update(['DocStatus' => self::DOC_STATUS_READY]) > 0;
    }

    /**
     * @param  list<string>  $rowIds
     * @return list<string>
     */
    private function bizDocIdsOfRows(array $rowIds): array
    {
        $rowIds = array_values(array_unique(array_filter(array_map(static fn ($id): string => trim((string) $id), $rowIds), static fn (string $id): bool => $id !== '')));
        $bizDocIds = [];
        foreach (array_chunk($rowIds, 1000) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach (DB::connection(self::CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->whereRaw("CONVERT(VARCHAR(64), RowId) IN ({$placeholders})", $chunk)
                ->selectRaw('DISTINCT CONVERT(VARCHAR(64), BizDocId) AS biz_doc_id')
                ->pluck('biz_doc_id') as $id) {
                $bizDocIds[trim((string) $id)] = true;
            }
        }

        return array_map('strval', array_keys($bizDocIds));
    }

    /**
     * @return list<string>
     */
    public function activeRowIds(string $bizDocId): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$bizDocId])
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->selectRaw('CONVERT(VARCHAR(64), RowId) AS row_id')
            ->pluck('row_id')
            ->map(static fn ($id): string => trim((string) $id))
            ->filter(static fn (string $id): bool => $id !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function headerDocStatus(string $bizDocId): ?int
    {
        $status = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), BizDocId) = ?', [$bizDocId])
            ->value('DocStatus');

        return $status === null ? null : (int) $status;
    }

    /**
     * Báo giá NCC đã được duyệt chọn (phiếu đánh giá approved) cho từng dòng PR; nhiều lần duyệt thì lấy lần mới nhất.
     *
     * @param  list<string>  $rowIds
     * @return array<string, object{row_id: string, arr_row_id_pr: string, row_id_qr: ?string, lead_time_days: mixed, biz_doc_id_qr: ?string}>
     */
    public function selectedQuotesByRowId(array $rowIds): array
    {
        $found = [];
        foreach (array_chunk($rowIds, 1000) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach (DB::connection('procurement')->select(
                "SELECT j.value AS row_id, qri.arr_row_id_pr, qi.row_id_qr, qi.lead_time_days, q.biz_doc_id_qr
                 FROM quotation_review_items ri
                 JOIN quotation_reviews r ON r.id = ri.quotation_review_id
                 JOIN quotation_request_items qri ON qri.id = ri.quotation_request_item_id
                 JOIN quotation_requests qr ON qr.id = qri.quotation_request_id
                 JOIN quotation_items qi ON qi.id = ri.selected_quotation_item_id
                 JOIN quotations q ON q.id = qi.quotation_id
                 CROSS APPLY OPENJSON(CASE WHEN ISJSON(qri.arr_row_id_pr) = 1 THEN qri.arr_row_id_pr ELSE '[]' END) j
                 WHERE r.status_id = ? AND qr.status_id <> ? AND qri.status_id <> ? AND j.value IN ({$placeholders})
                 ORDER BY r.id",
                [
                    QuotationStatus::idOf(QuotationStatus::SLUG_APPROVED),
                    QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                    QuotationStatus::idOf(QuotationStatus::SLUG_CANCELLED),
                    ...$chunk,
                ],
            ) as $row) {
                $found[(string) $row->row_id] = $row;
            }
        }

        return $found;
    }

    /**
     * Quantity9 của các dòng PR, dùng chia thành tiền khi nhiều dòng PR gộp chung 1 dòng báo giá.
     *
     * @param  list<string>  $rowIds
     * @return array<string, float>
     */
    public function quantitiesByRowId(array $rowIds): array
    {
        $found = [];
        foreach (array_chunk($rowIds, 1000) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach (DB::connection(self::CONNECTION)
                ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
                ->whereRaw("CONVERT(VARCHAR(64), RowId) IN ({$placeholders})", $chunk)
                ->selectRaw('CONVERT(VARCHAR(64), RowId) AS row_id, Quantity9 AS quantity')
                ->get() as $row) {
                $found[trim((string) $row->row_id)] = (float) $row->quantity;
            }
        }

        return $found;
    }

    /**
     * Mọi phiếu PR đang hoạt động (PurHH/PurTT/PurNL) trên Bravo — dùng cho backfill request_inquiries_detail.
     *
     * @return list<string>
     */
    public function listAllPrBizDocIds(): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::DOC_CODE)
            ->where('IsActive', 1)
            ->where(function ($q): void {
                $q->where('PurHH', 1)->orWhere('PurTT', 1)->orWhere('PurNL', 1);
            })
            ->orderBy('Id')
            ->selectRaw('CAST(BizDocId AS NVARCHAR(64)) AS biz_doc_id')
            ->pluck('biz_doc_id')
            ->map(static fn ($id): string => trim((string) $id))
            ->filter(static fn (string $id): bool => $id !== '')
            ->values()
            ->all();
    }

    /**
     * Ghi các dòng hàng (B30BizDocDetail) của 1 phiếu PR vào request_inquiries_detail và tính doc_status từng dòng:
     * dòng đã được duyệt chọn NCC hoặc đầu phiếu đã hoàn thiện → Đã hoàn thiện; còn lại theo đầu phiếu.
     * Chạy cho mọi phiếu PR; request_inquiry_id được nối khi phiếu đã có trong request_inquiries (sau khi gửi mail).
     */
    public function syncDetails(string $bizDocId): int
    {
        $requestInquiryId = (int) RequestInquiry::query()->where('biz_doc_id_pr', $bizDocId)->value('id') ?: null;
        if ($requestInquiryId !== null) {
            RequestInquiryDetail::query()
                ->where('biz_doc_id_pr', $bizDocId)
                ->whereNull('request_inquiry_id')
                ->update(['request_inquiry_id' => $requestInquiryId]);
        }

        $headerStatus = $this->headerDocStatus($bizDocId);
        if ($headerStatus === null) {
            return 0;
        }

        $rowIds = $this->activeRowIds($bizDocId);
        if ($rowIds === []) {
            return 0;
        }

        $selected = $headerStatus === self::DOC_STATUS_READY ? [] : $this->selectedQuotesByRowId($rowIds);
        $target = static fn (string $rowId): int => $headerStatus === self::DOC_STATUS_READY || isset($selected[$rowId])
            ? self::DOC_STATUS_READY
            : $headerStatus;

        $existing = RequestInquiryDetail::query()->where('biz_doc_id_pr', $bizDocId)->pluck('doc_status', 'row_id_pr')->all();
        $changes = [];
        foreach ($existing as $rowId => $current) {
            $want = $target((string) $rowId);
            if ((int) $current !== $want) {
                $changes[$want][] = (string) $rowId;
            }
        }
        foreach ($changes as $want => $ids) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                RequestInquiryDetail::query()->whereIn('row_id_pr', $chunk)->update(['doc_status' => $want, 'updated_at' => now()]);
            }
        }

        $missing = array_values(array_diff($rowIds, array_map('strval', array_keys($existing))));
        if ($missing === []) {
            return 0;
        }

        $now = now();
        $inserted = 0;
        // SQL Server caps a statement at 2100 bindings (6 per row).
        foreach (array_chunk($missing, 300) as $chunk) {
            try {
                RequestInquiryDetail::query()->insert(array_map(static fn (string $rowId): array => [
                    'request_inquiry_id' => $requestInquiryId,
                    'biz_doc_id_pr' => $bizDocId,
                    'row_id_pr' => $rowId,
                    'doc_status' => $target($rowId),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
                $inserted += count($chunk);
            } catch (UniqueConstraintViolationException) {
                // Another run inserted the same lines concurrently; next sync fills any gap.
            }
        }

        return $inserted;
    }

    public function markSent(string $bizDocId): void
    {
        RequestInquiry::query()
            ->where('biz_doc_id_pr', $bizDocId)
            ->where('is_sent_mail', false)
            ->update(['is_sent_mail' => true]);
    }

    /**
     * @return list<string>
     */
    public function listUnsentBizDocIds(int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return RequestInquiry::query()
            ->where('is_sent_mail', false)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('biz_doc_id_pr')
            ->map(static fn ($id): string => trim((string) $id))
            ->filter(static fn (string $id): bool => $id !== '')
            ->values()
            ->all();
    }

    public function getCheckpoint(): ?string
    {
        $raw = Cache::get(self::CHECKPOINT_CACHE_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            // Legacy key before pr-document rename.
            $raw = Cache::get('request_inquiry:b30_bizdoc:row_version');
        }
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return self::normalizeHex($raw);
    }

    public function saveCheckpoint(string $hex): void
    {
        $normalized = self::normalizeHex($hex);
        Cache::forever(self::CHECKPOINT_CACHE_KEY, $normalized);
        Cache::forever('request_inquiry:b30_bizdoc:row_version', $normalized);
    }

    public function getQrCheckpoint(): ?string
    {
        $raw = Cache::get(self::QR_CHECKPOINT_CACHE_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            $raw = Cache::get('request_inquiry:auto_qr:row_version');
        }
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return self::normalizeHex($raw);
    }

    public function saveQrCheckpoint(string $hex): void
    {
        $normalized = self::normalizeHex($hex);
        Cache::forever(self::QR_CHECKPOINT_CACHE_KEY, $normalized);
        Cache::forever('request_inquiry:auto_qr:row_version', $normalized);
    }

    public static function normalizeHex(string $hex): string
    {
        $clean = strtoupper((string) preg_replace('/[^0-9A-F]/i', '', $hex));

        return str_pad($clean === '' ? '0' : $clean, 16, '0', STR_PAD_LEFT);
    }

    public static function compareRowVersion(string $left, string $right): int
    {
        return strcmp(self::normalizeHex($left), self::normalizeHex($right));
    }

    public static function sqlBinaryLiteral(string $hex): string
    {
        return '0x'.self::normalizeHex($hex);
    }

    /**
     * @return array{
     *   id: int,
     *   biz_doc_id: string,
     *   doc_code: string,
     *   doc_status: int,
     *   doc_no: string,
     *   pur_employee_id: string,
     *   employee_id: string|null,
     *   pur_hh: int,
     *   pur_tt: int,
     *   pur_nl: int,
     *   row_version: string
     * }
     */
    private function mapBizDocRow(object $row): array
    {
        $employeeId = trim((string) ($row->employee_id ?? ''));

        return [
            'id' => (int) ($row->id ?? 0),
            'biz_doc_id' => trim((string) ($row->biz_doc_id ?? '')),
            'doc_code' => strtoupper(trim((string) ($row->doc_code ?? ''))),
            'doc_status' => (int) ($row->doc_status ?? 0),
            'doc_no' => trim((string) ($row->doc_no ?? '')),
            'pur_employee_id' => trim((string) ($row->pur_employee_id ?? '')),
            'employee_id' => $employeeId !== '' ? $employeeId : null,
            'pur_hh' => (int) ($row->pur_hh ?? 0),
            'pur_tt' => (int) ($row->pur_tt ?? 0),
            'pur_nl' => (int) ($row->pur_nl ?? 0),
            'row_version' => self::normalizeHex((string) ($row->row_version ?? '0')),
        ];
    }

    private function employeeLookupChunk(): int
    {
        return max(1, (int) config('services.pr_document.employee_lookup_chunk', 500));
    }
}
