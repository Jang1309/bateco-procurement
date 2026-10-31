<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierService
{
    private const CONNECTION = 'bravo';

    /**
     * Danh sách nhà cung cấp từ Bravo `B20Customer` (cột Name), phân trang + filter/sort theo colId AG Grid.
     *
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
        $colSql = [
            'id' => 'B20Customer.Id',
            'code' => 'B20Customer.Code',
            'name' => 'B20Customer.Name',
            'tax_reg_no' => 'B20Customer.TaxRegNo',
        ];
        $allowedSortKeys = array_keys($colSql);

        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.IsGroup', 0)
            ->where('B20Customer.IsActive', 1)
            ->selectRaw('B20Customer.Id AS id, B20Customer.Code AS code, B20Customer.TaxRegNo AS tax_reg_no, B20Customer.Name AS name');

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $query->where(function ($q) use ($kw): void {
                $q->whereRaw('(B20Customer.Name) LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('(B20Customer.Code) LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('(B20Customer.TaxRegNo) LIKE ?', ['%'.$kw.'%'])
                    ->orWhereRaw('CAST(B20Customer.Id AS NVARCHAR(50)) LIKE ?', ['%'.$kw.'%']);
            });
        }

        $applyOne = static function ($q, string $sqlCol, array $model, string $boolean): void {
            $type = strtolower((string) ($model['type'] ?? ''));
            $value = $model['filter'] ?? null;
            $raw = $boolean === 'orWhere' ? 'orWhereRaw' : 'whereRaw';

            if ($type === 'blank') {
                $q->{$raw}('('.$sqlCol.') IS NULL OR ('.$sqlCol.') = ?', ['']);

                return;
            }
            if ($type === 'notblank') {
                $q->{$raw}('('.$sqlCol.') IS NOT NULL AND ('.$sqlCol.') <> ?', ['']);

                return;
            }
            if ($value === null || $value === '') {
                return;
            }

            match ($type) {
                'equals' => $q->{$raw}('('.$sqlCol.') = ?', [$value]),
                'notequal' => $q->{$raw}('('.$sqlCol.') <> ?', [$value]),
                'startswith' => $q->{$raw}('('.$sqlCol.') LIKE ?', [$value.'%']),
                'endswith' => $q->{$raw}('('.$sqlCol.') LIKE ?', ['%'.$value]),
                'lessthan' => $q->{$raw}('('.$sqlCol.') < ?', [$value]),
                'lessthanorequal' => $q->{$raw}('('.$sqlCol.') <= ?', [$value]),
                'greaterthan' => $q->{$raw}('('.$sqlCol.') > ?', [$value]),
                'greaterthanorequal' => $q->{$raw}('('.$sqlCol.') >= ?', [$value]),
                'notcontains' => $q->{$raw}('('.$sqlCol.') NOT LIKE ?', ['%'.$value.'%']),
                default => $q->{$raw}('('.$sqlCol.') LIKE ?', ['%'.$value.'%']),
            };
        };

        foreach ($filters as $col => $model) {
            if (
                ! is_string($col)
                || ! preg_match('/^[A-Za-z0-9_]+$/', $col)
                || ! isset($colSql[$col])
                || ! is_array($model)
            ) {
                continue;
            }
            $sqlCol = $colSql[$col];

            if (
                isset($model['operator'], $model['conditions'])
                && is_string($model['operator'])
                && is_array($model['conditions'])
                && $model['conditions'] !== []
            ) {
                $joinMethod = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $conditions = array_values(array_filter($model['conditions'], 'is_array'));
                $query->where(function ($q) use ($sqlCol, $conditions, $joinMethod, $applyOne): void {
                    foreach ($conditions as $index => $condition) {
                        $boolean = $index === 0 ? 'where' : $joinMethod;
                        $applyOne($q, $sqlCol, $condition, $boolean);
                    }
                });

                continue;
            }

            if (
                isset($model['operator'], $model['condition1'], $model['condition2'])
                && is_string($model['operator'])
            ) {
                $joinMethod = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $c1 = is_array($model['condition1']) ? $model['condition1'] : null;
                $c2 = is_array($model['condition2']) ? $model['condition2'] : null;
                $query->where(function ($q) use ($sqlCol, $c1, $c2, $joinMethod, $applyOne): void {
                    if ($c1) {
                        $applyOne($q, $sqlCol, $c1, 'where');
                    }
                    if ($c2) {
                        $applyOne($q, $sqlCol, $c2, $joinMethod);
                    }
                });

                continue;
            }

            $applyOne($query, $sqlCol, $model, 'where');
        }

        $total = (int) (clone $query)->count();

        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
        if ($sort !== null && preg_match('/^[A-Za-z0-9_]+$/', $sort) && in_array($sort, $allowedSortKeys, true)) {
            $query->orderByRaw($colSql[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw('B20Customer.Name ASC');
        }

        $offset = ($page - 1) * $perPage;
        $rows = $query->offset($offset)->limit($perPage)->get();

        return [
            'items' => $rows->map(fn ($r) => (array) $r)->all(),
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(?int $id = null, ?string $companyCode = null): ?array
    {
        $normalizedCompanyCode = trim((string) $companyCode);
        if ($id === null && $normalizedCompanyCode === '') {
            return null;
        }

        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('B20Customer.IsGroup', 0)
            ->where('B20Customer.IsActive', 1);

        if ($id !== null) {
            $query->where('B20Customer.Id', $id);
        } else {
            $query->where('B20Customer.Code', $normalizedCompanyCode);
        }

        $row = $query
            ->leftJoin(DB::raw('B20Bank WITH (NOLOCK)'), function ($join): void {
                $join->on(DB::raw('B20Bank.Id'), '=', DB::raw('TRY_CAST(NULLIF(RTRIM(B20Customer.BankName), \'\') AS INT)'));
            })
            ->selectRaw('
                    B20Customer.Id AS id,
                    B20Customer.Code AS code,
                    B20Customer.Name AS name,
                    B20Customer.Name2 AS name2,
                    B20Customer.ShortName AS short_name,
                    B20Customer.TaxRegNo AS tax_reg_no,
                    B20Customer.Address AS address,
                    B20Customer.BillingAddress AS billing_address,
                    B20Customer.Person AS representative_name,
                    B20Customer.PersonTel AS representative_tel,
                    B20Customer.Tel AS tel,
                    B20Customer.Email AS representative_email,
                    B20Customer.Fax AS fax,
                    B20Customer.Birthday AS birthday,
                    B20Customer.BankAccountNo AS bank_account_no,
                    B20Bank.Id AS bank_id,
                    B20Bank.Name AS bank_name,
                    B20Customer.TerritoryCode AS territory_code
                ')
            ->first();

        if ($row === null) {
            return null;
        }

        $result = (array) $row;
        if ($result['bank_id'] !== null) {
            $result['bank_id'] = (int) $result['bank_id'];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function updateById(int $id, array $payload): ?array
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            return null;
        }

        $oldCode = trim((string) ($existing['code'] ?? ''));

        $toNonEmptyString = static function (mixed $value): ?string {
            if (! is_string($value)) {
                return null;
            }
            $normalized = trim($value);

            return $normalized !== '' ? $normalized : null;
        };
        $updates = [];
        $stringFields = [
            'code' => 'Code',
            'name' => 'Name',
            'name2' => 'Name2',
            'short_name' => 'ShortName',
            'tax_reg_no' => 'TaxRegNo',
            'address' => 'Address',
            'billing_address' => 'BillingAddress',
            'representative_name' => 'Person',
            'representative_tel' => 'PersonTel',
            'tel' => 'Tel',
            'fax' => 'Fax',
            'territory_code' => 'TerritoryCode',
            'bank_account_no' => 'BankAccountNo',
        ];
        foreach ($stringFields as $payloadKey => $column) {
            if (! array_key_exists($payloadKey, $payload)) {
                continue;
            }
            $normalized = $toNonEmptyString($payload[$payloadKey] ?? null);
            if ($normalized !== null) {
                $updates[$column] = $normalized;
            }
        }
        if (array_key_exists('representative_email', $payload)) {
            $representativeEmail = $toNonEmptyString($payload['representative_email'] ?? null);
            if ($representativeEmail !== null) {
                $updates['Email'] = mb_strtolower($representativeEmail);
            }
        }
        if (array_key_exists('birthday', $payload)) {
            $birthday = $toNonEmptyString($payload['birthday'] ?? null);
            $updates['Birthday'] = $birthday;
        }
        if (array_key_exists('bank_id', $payload)) {
            $bankIdRaw = $payload['bank_id'];
            if ($bankIdRaw === null || $bankIdRaw === '') {
                $updates['BankName'] = null;
            } else {
                $bankId = (int) $bankIdRaw;
                $bankExists = DB::connection(self::CONNECTION)
                    ->table(DB::raw('B20Bank WITH (NOLOCK)'))
                    ->where('B20Bank.Id', $bankId)
                    ->where('B20Bank.IsGroup', 0)
                    ->where('B20Bank.IsActive', 1)
                    ->exists();
                if ($bankExists) {
                    $updates['BankName'] = (string) $bankId;
                }
            }
        }

        if (isset($updates['Code'])) {
            $newCode = (string) $updates['Code'];
            $duplicate = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Customer WITH (NOLOCK)'))
                ->where('B20Customer.Id', '!=', $id)
                ->where('B20Customer.IsGroup', 0)
                ->where('B20Customer.IsActive', 1)
                ->where('B20Customer.Code', $newCode)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => [__('api.supplier.code_exists')],
                ]);
            }
        }

        if ($updates !== []) {
            DB::connection(self::CONNECTION)
                ->table('B20Customer')
                ->where('Id', $id)
                ->update($updates);
        }

        $updated = $this->findById($id);
        if ($updated === null) {
            return null;
        }

        return $updated;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listEmployees(
        int $supplierId,
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'asc',
    ): array {
        $supplier = $this->findById($supplierId);
        $companyCode = trim((string) ($supplier['code'] ?? ''));
        if ($companyCode === '') {
            return ['items' => [], 'total' => 0];
        }

        $customerId = (int) ($supplier['id'] ?? 0);
        if ($customerId <= 0) {
            return ['items' => [], 'total' => 0];
        }

        $colSql = [
            'username' => 'u.username',
            'name' => 'up.name',
            'email' => 'up.email',
            'tel' => 'up.tel',
        ];

        $query = DB::table('profiles as up')
            ->join('users as u', 'u.id', '=', 'up.user_id')
            ->where('up.customer_id', '=', $customerId)
            ->select([
                'u.id as user_id',
                'u.username as username',
                'up.name as name',
                'up.email as email',
                'up.tel as tel',
            ]);

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $query->where(function ($q) use ($kw): void {
                $q->where('u.username', 'like', '%'.$kw.'%')
                    ->orWhere('up.name', 'like', '%'.$kw.'%')
                    ->orWhere('up.email', 'like', '%'.$kw.'%')
                    ->orWhere('up.tel', 'like', '%'.$kw.'%');
            });
        }

        foreach ($filters as $col => $model) {
            if (! is_string($col) || ! isset($colSql[$col]) || ! is_array($model)) {
                continue;
            }
            $value = $model['filter'] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $query->where($colSql[$col], 'like', '%'.$value.'%');
        }

        $total = (int) (clone $query)->count();

        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
        if ($sort !== null && isset($colSql[$sort])) {
            $query->orderBy($colSql[$sort], $validOrder);
        } else {
            $query->orderBy('u.username', 'asc');
        }

        return [
            'items' => $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->map(fn ($r) => (array) $r)->all(),
            'total' => $total,
        ];
    }
}
