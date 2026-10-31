<?php

namespace App\Repositories;

use App\Models\RequestInquiry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RequestInquiryRepository
{
    public const CONNECTION = 'bravo';

    public const DOC_CODE = 'PR';

    public const DOC_STATUS_READY = 4;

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
