<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class CurrencyRepository
{
    private const CONNECTION = 'bravo';

    private const TABLE = 'B20Currency';

    private const DETAIL_TABLE = 'B20CurrencyDetail';

    /** @var array<string, string> */
    private const LIST_COL_SQL = [
        'id' => 'B20Currency.Id',
        'code' => 'B20Currency.Code',
        'name' => 'B20Currency.Name',
        'name_english' => 'B20Currency.Name_English',
        'subunit' => 'B20Currency.Subunit',
        'subunit_english' => 'B20Currency.Subunit_English',
        'symbol' => 'B20Currency.Symbol',
        'rate_operator' => 'B20Currency.ExchangeRateOperator',
        'decimal_round' => 'B20Currency.DecimalRound',
        'format' => 'B20Currency.Format',
    ];

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'asc',
    ): array {
        $colSql = self::LIST_COL_SQL;
        $allowedSortKeys = array_keys($colSql);

        $query = $this->baseActiveQuery()
            ->selectRaw('
                B20Currency.Id AS id,
                RTRIM(B20Currency.Code) AS code,
                B20Currency.Name AS name,
                B20Currency.Name_English AS name_english,
                B20Currency.Subunit AS subunit,
                B20Currency.Subunit_English AS subunit_english,
                RTRIM(B20Currency.Symbol) AS symbol,
                B20Currency.ExchangeRateOperator AS rate_operator,
                B20Currency.DecimalRound AS decimal_round,
                B20Currency.Format AS format
            ');

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $query->where(function ($q) use ($kw): void {
                $q->whereRaw('B20Currency.Name LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('B20Currency.Code LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('B20Currency.Symbol LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('CAST(B20Currency.Id AS NVARCHAR(50)) LIKE ?', ['%'.$kw.'%']);
            });
        }

        $this->applyAgGridFilters($query, $filters, $colSql);

        $total = (int) (clone $query)->count();

        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
        if ($sort !== null && preg_match('/^[A-Za-z0-9_]+$/', $sort) && in_array($sort, $allowedSortKeys, true)) {
            $query->orderByRaw($colSql[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw("CASE WHEN RTRIM(B20Currency.Code) = 'VND' THEN 0 ELSE 1 END")
                ->orderByRaw('B20Currency.Code ASC');
        }

        $offset = max(0, ($page - 1) * $perPage);
        $rows = $query->offset($offset)->limit($perPage)->get();

        return [
            'items' => $rows->map(fn ($r) => $this->normalizeRow((array) $r))->all(),
            'total' => $total,
        ];
    }

    public function findById(int $id): ?array
    {
        $row = $this->baseActiveQuery()
            ->selectRaw('
                B20Currency.Id AS id,
                RTRIM(B20Currency.Code) AS code,
                B20Currency.Name AS name,
                B20Currency.Name_English AS name_english,
                B20Currency.Subunit AS subunit,
                B20Currency.Subunit_English AS subunit_english,
                RTRIM(B20Currency.Symbol) AS symbol,
                B20Currency.DecimalRound AS decimal_round,
                B20Currency.ExchangeRateOperator AS rate_operator,
                B20Currency.MoneyDiffValue AS money_diff_value,
                B20Currency.VATDiffValue AS vat_diff_value,
                RTRIM(B20Currency.SegmentAccount1) AS segment_account1,
                RTRIM(B20Currency.SegmentAccount2) AS segment_account2,
                RTRIM(B20Currency.SegmentAccount3) AS segment_account3,
                B20Currency.Format AS format
            ')
            ->where('B20Currency.Id', $id)
            ->first();

        return $row === null ? null : $this->normalizeRow((array) $row, true, $this->findLatestDetailByCode(trim((string) $row->code)));
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw(self::TABLE.' WITH (NOLOCK)'))
            ->where('IsGroup', 0)
            ->whereRaw('RTRIM(Code) = ?', [strtoupper(trim($code))]);

        if ($ignoreId !== null) {
            $query->where('Id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    public function activeIdExists(int $id): bool
    {
        return $this->baseActiveQuery()
            ->where('B20Currency.Id', $id)
            ->exists();
    }

    public function activeCodeExists(string $code): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return false;
        }

        return $this->baseActiveQuery()
            ->whereRaw('RTRIM(B20Currency.Code) = ?', [$code])
            ->exists();
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, array{name: string}>
     */
    public function mapByCodes(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn ($code) => strtoupper(trim((string) $code)),
            $codes
        ), static fn (string $code) => $code !== '')));

        if ($codes === []) {
            return [];
        }

        $rows = DB::connection(self::CONNECTION)
            ->table(DB::raw(self::TABLE.' WITH (NOLOCK)'))
            ->where('IsGroup', 0)
            ->whereIn(DB::raw('RTRIM(Code)'), $codes)
            ->selectRaw('RTRIM(Code) AS code, Name AS name')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) $row->code));
            $map[$code] = [
                'name' => trim((string) $row->name),
            ];
        }

        return $map;
    }

    public function create(array $payload): array
    {
        $code = strtoupper(trim((string) $payload['code']));

        return DB::connection(self::CONNECTION)->transaction(function () use ($payload, $code): array {
            $id = DB::connection(self::CONNECTION)
                ->table(self::TABLE)
                ->insertGetId([
                    'Code' => $code,
                    'Name' => trim((string) $payload['name']),
                    'Name_English' => trim((string) ($payload['name_english'] ?? '')),
                    'Subunit' => trim((string) ($payload['subunit'] ?? '')),
                    'Subunit_English' => trim((string) ($payload['subunit_english'] ?? '')),
                    'Symbol' => $this->padSymbol((string) $payload['symbol']),
                    'SegmentAccount1' => trim((string) ($payload['segment_account1'] ?? '')),
                    'SegmentAccount2' => trim((string) ($payload['segment_account2'] ?? '')),
                    'SegmentAccount3' => trim((string) ($payload['segment_account3'] ?? '')),
                    'DecimalRound' => (int) $payload['decimal_round'],
                    'ExchangeRateOperator' => ! empty($payload['rate_operator']) ? 1 : 0,
                    'MoneyDiffValue' => self::formatNumeric($payload['money_diff_value'], 2),
                    'VATDiffValue' => self::formatNumeric($payload['vat_diff_value'], 2),
                    'IsGroup' => 0,
                    'IsActive' => 1,
                ]);

            $this->insertDetail($code, $payload);

            return $this->findById((int) $id) ?? ['id' => (int) $id];
        });
    }

    public function update(int $id, array $payload): array
    {
        $existingCode = $this->findCodeById($id);
        if ($existingCode === null) {
            return ['id' => $id];
        }

        $nextCode = array_key_exists('code', $payload)
            ? strtoupper(trim((string) $payload['code']))
            : $existingCode;

        return DB::connection(self::CONNECTION)->transaction(function () use ($id, $payload, $existingCode, $nextCode): array {
            $updates = [
                'Name' => trim((string) $payload['name']),
                'Name_English' => trim((string) ($payload['name_english'] ?? '')),
                'Subunit' => trim((string) ($payload['subunit'] ?? '')),
                'Subunit_English' => trim((string) ($payload['subunit_english'] ?? '')),
                'Symbol' => $this->padSymbol((string) $payload['symbol']),
                'SegmentAccount1' => trim((string) ($payload['segment_account1'] ?? '')),
                'SegmentAccount2' => trim((string) ($payload['segment_account2'] ?? '')),
                'SegmentAccount3' => trim((string) ($payload['segment_account3'] ?? '')),
                'DecimalRound' => (int) $payload['decimal_round'],
                'ExchangeRateOperator' => ! empty($payload['rate_operator']) ? 1 : 0,
                'MoneyDiffValue' => self::formatNumeric($payload['money_diff_value'], 2),
                'VATDiffValue' => self::formatNumeric($payload['vat_diff_value'], 2),
            ];

            if ($nextCode !== $existingCode) {
                $updates['Code'] = $nextCode;
            }

            DB::connection(self::CONNECTION)
                ->table(self::TABLE)
                ->where('Id', $id)
                ->where('IsGroup', 0)
                ->update($updates);

            $this->saveDetail($existingCode, $nextCode, $payload);

            return $this->findById($id) ?? ['id' => $id];
        });
    }

    public function deactivate(int $id): void
    {
        DB::connection(self::CONNECTION)
            ->table(self::TABLE)
            ->where('Id', $id)
            ->where('IsGroup', 0)
            ->update(['IsActive' => 0]);
    }

    public function findCodeById(int $id): ?string
    {
        $code = DB::connection(self::CONNECTION)
            ->table(DB::raw(self::TABLE.' WITH (NOLOCK)'))
            ->where('Id', $id)
            ->value('Code');

        return $code === null ? null : strtoupper(trim((string) $code));
    }

    /**
     * @return list<array{id: int, name: string, code: string, amount: float}>
     */
    public function lookupActive(): array
    {
        $rows = $this->baseActiveQuery()
            ->selectRaw('
                B20Currency.Id AS id,
                B20Currency.Name AS name,
                RTRIM(B20Currency.Code) AS code
            ')
            ->orderByRaw("CASE WHEN RTRIM(B20Currency.Code) = 'VND' THEN 0 ELSE 1 END")
            ->orderByRaw('B20Currency.Code ASC')
            ->get();

        return $rows->map(function ($row) {
            $code = trim((string) $row->code);
            $detail = $this->findLatestDetailByCode($code);
            $amount = (float) ($detail['buying_rate'] ?? 1);

            return [
                'id' => (int) $row->id,
                'name' => trim((string) $row->name),
                'code' => $code,
                'amount' => $amount > 0 ? $amount : 1.0,
            ];
        })->all();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function enrichQuotationItems(array $items): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn (array $row) => strtoupper(trim((string) ($row['currency_code'] ?? ''))),
            $items
        ), static fn (string $code) => $code !== '')));

        if ($codes === []) {
            return $items;
        }

        $map = $this->mapByCodes($codes);

        foreach ($items as $index => $row) {
            $code = strtoupper(trim((string) ($row['currency_code'] ?? '')));
            if ($code === '') {
                continue;
            }

            if (isset($map[$code])) {
                $items[$index]['currency_name'] = $map[$code]['name'];
            }

            $storedRate = $row['currency_rate'] ?? null;
            if ($storedRate !== null && $storedRate !== '' && (float) $storedRate > 0) {
                $items[$index]['currency_rate'] = (float) $storedRate;
                continue;
            }

            if (! isset($map[$code])) {
                continue;
            }

            $detail = $this->findLatestDetailByCode($code);
            $amount = (float) ($detail['buying_rate'] ?? 1);
            $items[$index]['currency_rate'] = $amount > 0 ? $amount : 1;
        }

        return $items;
    }

    /**
     * Tỷ giá mua từ danh mục tiền tệ (B20CurrencyDetail), áp dụng cho mọi loại tiền kể cả VND.
     */
    public function buyingRateForCode(string $code): float
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 1.0;
        }

        $detail = $this->findLatestDetailByCode($code);
        $amount = (float) ($detail['buying_rate'] ?? 1);

        return $amount > 0 ? $amount : 1.0;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findLatestDetailByCode(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }

        $row = DB::connection(self::CONNECTION)
            ->table(DB::raw(self::DETAIL_TABLE.' WITH (NOLOCK)'))
            ->selectRaw('
                Id AS id,
                RTRIM(Code) AS code,
                StartDate AS start_date,
                BuyingExchangeRate AS buying_rate,
                SellingExchangeRate AS selling_rate,
                Description AS description
            ')
            ->whereRaw('RTRIM(Code) = ?', [$code])
            ->orderByDesc('StartDate')
            ->orderByDesc('Id')
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'code' => trim((string) $row->code),
            'start_date' => $this->formatDetailDate($row->start_date),
            'buying_rate' => (float) $row->buying_rate,
            'selling_rate' => (float) $row->selling_rate,
            'description' => trim((string) ($row->description ?? '')),
        ];
    }

    private static function formatNumeric(mixed $value, int $scale): string
    {
        return number_format((float) $value, $scale, '.', '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function insertDetail(string $code, array $payload): void
    {
        DB::connection(self::CONNECTION)
            ->table(self::DETAIL_TABLE)
            ->insert([
                'Code' => $code,
                'StartDate' => (string) $payload['start_date'],
                'BuyingExchangeRate' => self::formatNumeric($payload['buying_rate'], 5),
                'SellingExchangeRate' => self::formatNumeric($payload['selling_rate'], 5),
                'Description' => trim((string) ($payload['description'] ?? '')),
            ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function saveDetail(string $previousCode, string $nextCode, array $payload): void
    {
        $detail = $this->findLatestDetailByCode($previousCode);
        $detailPayload = [
            'Code' => $nextCode,
            'StartDate' => (string) $payload['start_date'],
            'BuyingExchangeRate' => self::formatNumeric($payload['buying_rate'], 5),
            'SellingExchangeRate' => self::formatNumeric($payload['selling_rate'], 5),
            'Description' => trim((string) ($payload['description'] ?? '')),
        ];

        if ($detail === null) {
            $this->insertDetail($nextCode, $payload);

            return;
        }

        DB::connection(self::CONNECTION)
            ->table(self::DETAIL_TABLE)
            ->where('Id', (int) $detail['id'])
            ->update($detailPayload);
    }

    private function formatDetailDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $timestamp = strtotime((string) $value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    private function baseActiveQuery()
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw(self::TABLE.' WITH (NOLOCK)'))
            ->where('B20Currency.IsGroup', 0)
            ->where('B20Currency.IsActive', 1);
    }

    /**
     * @param  array<string, string>  $colSql
     */
    private function applyAgGridFilters($query, array $filters, array $colSql): void
    {
        foreach ($filters as $col => $model) {
            if (
                ! is_string($col)
                || ! preg_match('/^[A-Za-z0-9_]+$/', $col)
                || ! isset($colSql[$col])
                || ! is_array($model)
            ) {
                continue;
            }

            $text = trim((string) ($model['filter'] ?? ''));
            if ($text === '') {
                continue;
            }

            $query->whereRaw('('.$colSql[$col].') LIKE ?', ['%'.$text.'%']);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $detail
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row, bool $detail = false, ?array $detailRow = null): array
    {
        $normalized = [
            'id' => (int) ($row['id'] ?? 0),
            'code' => trim((string) ($row['code'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
            'name_english' => trim((string) ($row['name_english'] ?? '')),
            'subunit' => trim((string) ($row['subunit'] ?? '')),
            'subunit_english' => trim((string) ($row['subunit_english'] ?? '')),
            'symbol' => trim((string) ($row['symbol'] ?? '')),
            'rate_operator' => (int) ($row['rate_operator'] ?? 0),
            'decimal_round' => (int) ($row['decimal_round'] ?? 0),
            'format' => isset($row['format']) ? trim((string) $row['format']) : null,
        ];

        if ($detail) {
            $normalized['money_diff_value'] = (float) ($row['money_diff_value'] ?? 0);
            $normalized['vat_diff_value'] = (float) ($row['vat_diff_value'] ?? 0);
            $normalized['segment_account1'] = trim((string) ($row['segment_account1'] ?? ''));
            $normalized['segment_account2'] = trim((string) ($row['segment_account2'] ?? ''));
            $normalized['segment_account3'] = trim((string) ($row['segment_account3'] ?? ''));
            $normalized['currency_detail_id'] = $detailRow['id'] ?? null;
            $normalized['start_date'] = $detailRow['start_date'] ?? null;
            $normalized['buying_rate'] = isset($detailRow['buying_rate'])
                ? (float) $detailRow['buying_rate']
                : null;
            $normalized['selling_rate'] = isset($detailRow['selling_rate'])
                ? (float) $detailRow['selling_rate']
                : null;
            $normalized['description'] = trim((string) ($detailRow['description'] ?? ''));
        }

        return $normalized;
    }

    private function padSymbol(string $symbol): string
    {
        $symbol = trim($symbol);

        return $symbol === '' ? ' ' : mb_substr($symbol, 0, 1);
    }
}
