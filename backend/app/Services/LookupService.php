<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Data\Bundle\Reader\PhpBundleReader;
use Symfony\Component\Intl\Intl;

class LookupService
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    private const CONNECTION = 'bravo';

    private const TTL = 300;

    /** @var array<string, array<string, string>> */
    private array $bundledCountryNames = [];

    /**
     * @return list<array{code: string, name: string}>
     */
    public function productGroups(): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('b20ItemGroup WITH (NOLOCK)'))
            ->select('code', 'name')
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->orderBy('name')
            ->get()
            ->map(fn ($row) => ['code' => $row->code, 'name' => $row->name])
            ->all();
    }

    /**
     * @return array{items: list<array{code: string, name: string, unit: string, item_group_code: string, item_group_name: string}>, total: int}
     */
    public function items(?string $q = null, int $page = 1, int $perPage = 50): array
    {
        $search = trim((string) ($q ?? ''));
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $cacheKey = 'lookup:items:'.md5(serialize([$search, $page, $perPage]));

        return Cache::remember($cacheKey, self::TTL, function () use ($search, $page, $perPage) {
            $query = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Item WITH (NOLOCK)'))
                ->leftJoin(DB::raw('B20ItemGroup WITH (NOLOCK)'), 'B20Item.itemGroupCode', '=', 'B20ItemGroup.code')
                ->where('B20Item.IsGroup', 0)
                ->where('B20Item.IsActive', 1)
                ->orderBy('B20Item.code');

            if ($search !== '') {
                $query->where(function ($q2) use ($search): void {
                    $q2->where('B20Item.code', 'like', '%'.$search.'%')
                        ->orWhere('B20Item.Name', 'like', '%'.$search.'%');
                });
            }

            $total = (int) (clone $query)->count();
            $rows = $query
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->selectRaw('
                    B20Item.Id              AS id,
                    B20Item.code            AS code,
                    B20Item.Name            AS name,
                    B20Item.Unit            AS unit,
                    B20ItemGroup.code       AS item_group_code,
                    B20ItemGroup.Name       AS item_group_name
                ')
                ->get()
                ->map(static fn ($row) => [
                    'id' => (int) ($row->id ?? 0),
                    'code' => trim((string) ($row->code ?? '')),
                    'name' => trim((string) ($row->name ?? '')),
                    'unit' => trim((string) ($row->unit ?? '')),
                    'item_group_code' => trim((string) ($row->item_group_code ?? '')),
                    'item_group_name' => trim((string) ($row->item_group_name ?? '')),
                ])
                ->filter(static fn (array $row): bool => $row['code'] !== '' && $row['id'] > 0)
                ->values()
                ->all();

            return [
                'items' => $rows,
                'total' => $total,
            ];
        });
    }

    /**
     * Dự án / sản phẩm từ Bravo B20Product (cột ProductId trên B30BizDocDetail).
     *
     * @return array{items: list<array{id: int, code: string, name: string}>, total: int}
     */
    public function products(?string $q = null, int $page = 1, int $perPage = 50): array
    {
        $search = trim((string) ($q ?? ''));
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $cacheKey = 'lookup:products:'.md5(serialize([$search, $page, $perPage]));

        return Cache::remember($cacheKey, self::TTL, function () use ($search, $page, $perPage) {
            $query = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Product WITH (NOLOCK)'))
                ->where('IsGroup', 0)
                ->where('IsActive', 1)
                ->orderBy('Code');

            if ($search !== '') {
                $query->where(function ($q2) use ($search): void {
                    $q2->where('Code', 'like', '%'.$search.'%')
                        ->orWhere('Name', 'like', '%'.$search.'%');
                    if (ctype_digit($search)) {
                        $q2->orWhere('Id', (int) $search);
                    }
                });
            }

            $total = (int) (clone $query)->count();
            $rows = $query
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->selectRaw('
                    Id    AS id,
                    Code  AS code,
                    Name  AS name
                ')
                ->get()
                ->map(static fn ($row) => [
                    'id' => (int) ($row->id ?? 0),
                    'code' => trim((string) ($row->code ?? '')),
                    'name' => trim((string) ($row->name ?? '')),
                ])
                ->filter(static fn (array $row): bool => $row['id'] > 0)
                ->values()
                ->all();

            return [
                'items' => $rows,
                'total' => $total,
            ];
        });
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function manufacturers(): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Manufacturer WITH (NOLOCK)'))
            ->select('code', 'name')
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->orderBy('name')
            ->get()
            ->map(fn ($row) => ['code' => $row->code, 'name' => $row->name])
            ->all();
    }

    /**
     * User nội bộ cho dropdown người phụ trách (RFQ, …).
     *
     * @return list<array{id: int, username: string, name: string}>
     */
    public function internalUsers(User $actor): array
    {
        return app(\App\Services\AuthIdentityClient::class)->call('lookup_internal_users', [
            'actor_id' => (int) $actor->id,
        ]) ?? [];
    }

    /**
     * @return Collection<int, object>
     */
    private function queryAllInternalUsers()
    {
        return DB::table('users')
            ->where('users.type', 'internal')
            ->orderBy('users.username')
            ->get(['users.id', 'users.username']);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{id: int, username: string, name: string}>
     */
    private function mapInternalUserLookupRows(Collection $rows): array
    {
        $names = $this->userRepository->resolveDisplayNamesByUserIds(
            $rows->map(static fn ($row) => (int) $row->id)->all()
        );

        return $rows->map(static function ($row) use ($names) {
            $id = (int) $row->id;
            $username = (string) $row->username;

            return [
                'id' => $id,
                'username' => $username,
                'name' => $names[$id] ?? $username,
            ];
        })->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{id: int, username: string, name: string}>
     */
    private function mapSupplierUserLookupRows(Collection $rows): array
    {
        $names = $this->userRepository->resolveDisplayNamesByUserIds(
            $rows->map(static fn ($row) => (int) $row->id)->all()
        );

        return $rows->map(static function ($row) use ($names) {
            $id = (int) $row->id;
            $username = (string) $row->username;

            return [
                'id' => $id,
                'username' => $username,
                'name' => $names[$id] ?? $username,
            ];
        })->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function employees(?int $excludeUserId = null): array
    {
        $excludeEmployeeId = $this->resolveBravoEmployeeIdForUser($excludeUserId);

        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Employee WITH (NOLOCK)'))
            ->select('Id as id', 'Name as name')
            ->where('IsGroup', 0)
            ->where('IsActive', 1);

        if ($excludeEmployeeId !== null) {
            $query->where('Id', '!=', $excludeEmployeeId);
        }

        return $query
            ->orderBy('Name')
            ->get()
            ->map(static fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
            ])
            ->all();
    }

    private function resolveBravoEmployeeIdForUser(?int $userId): ?int
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $detail = $this->userRepository->findInternalUserWithPersonalProfile($userId);
        if ($detail === null) {
            return null;
        }

        $personal = $detail['personal'] ?? null;
        if (! is_array($personal)) {
            return null;
        }

        $employeeId = (int) ($personal['employee_id'] ?? 0);

        return $employeeId > 0 ? $employeeId : null;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function genders(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('DMCBNV_GioiTinh', $userLanguage);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function paymentTerms(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('PAYMENT_TERMS', $userLanguage);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function shipVia(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('SHIP_VIA', $userLanguage);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function freightTerms(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('FREIGHT_TERMS', $userLanguage);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function fobPoint(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('FOB_POINT', $userLanguage);
    }

    /**
     * Loại mua hàng của đơn đặt hàng mua.
     *
     * @return list<array{code: string, name: string}>
     */
    public function purchaseTypes(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('TransType_PO', $userLanguage);
    }

    /**
     * User supplier theo mã công ty (dropdown nhân viên NCC, …).
     *
     * @return list<array{id: int, username: string, name: string}>
     */
    public function lookupSupplierUsers(User $actor, ?int $customerId, ?int $excludeUserId = null): array
    {
        $rows = app(\App\Services\AuthIdentityClient::class)->call('lookup_supplier_users', [
            'actor_id' => (int) $actor->id,
            'customer_id' => $customerId,
            'exclude_user_id' => $excludeUserId,
        ]);

        return is_array($rows) ? $rows : [];
    }

    public function supplierUsers(): array
    {
        $rows = app(\App\Services\AuthIdentityClient::class)->call('supplier_users');

        return is_array($rows) ? $rows : [];
    }

    public function supplierCompanies(?string $q = null, int $page = 1, int $perPage = 50): array
    {
        $search = trim((string) ($q ?? ''));
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $cacheKey = 'lookup:supplier_companies:'.md5(serialize([$search, $page, $perPage]));

        return Cache::remember($cacheKey, self::TTL, function () use ($search, $page, $perPage) {
            $query = DB::connection(self::CONNECTION)
                ->table(DB::raw('B20Customer WITH (NOLOCK)'))
                ->select('Id', 'Code', 'Name')
                ->where('IsGroup', 0)
                ->where('IsActive', 1)
                ->whereNotNull('Code')
                ->where('Code', '<>', '')
                ->orderBy('Name');

            if ($search !== '') {
                $query->where(function ($q2) use ($search): void {
                    $q2->where('Name', 'like', '%'.$search.'%')
                        ->orWhere('Code', 'like', '%'.$search.'%');
                    if (ctype_digit($search)) {
                        $q2->orWhere('Id', (int) $search);
                    }
                });
            }

            $total = (int) (clone $query)->count();
            $rows = $query
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get()
                ->map(fn ($row) => [
                    'id' => (int) $row->Id,
                    'company_code' => (string) $row->Code,
                    'name' => (string) $row->Name,
                ])
                ->all();

            return [
                'items' => $rows,
                'total' => $total,
            ];
        });
    }

    /**
     * @return list<array{id: int, name: string, code: string, amount: float}>
     */
    public function currencies(): array
    {
        return app(CurrencyService::class)->lookupActive();
    }

    /**
     * Danh sách thuế từ Bravo `B20Tax` (chỉ dòng chi tiết, đang hiệu lực).
     *
     * @return list<array{code: string, name: string, rate: float}>
     */
    public function taxes(?string $userLanguage = null): array
    {
        $lang = strtolower(trim((string) ($userLanguage ?? app()->getLocale()))) === 'en' ? 'en' : 'vi';
        $nameCol = $lang === 'en' ? 'B20Tax.Name2' : 'B20Tax.Name';

        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Tax WITH (NOLOCK)'))
            ->selectRaw("B20Tax.Code AS code, {$nameCol} AS name, B20Tax.Rate AS rate")
            ->where('B20Tax.IsGroup', 0)
            ->where('B20Tax.IsActive', 1)
            ->orderBy('B20Tax.Code')
            ->get()
            ->map(static fn ($row) => [
                'code' => trim((string) $row->code),
                'name' => trim((string) $row->name),
                'rate' => (float) $row->rate,
            ])
            ->all();
    }

    /**
     * Danh sách ngân hàng từ Bravo `B20Bank` (phân trang + tìm kiếm).
     *
     * @return array{items: list<array{id: int, name: string}>, total: int}
     */
    public function banks(?string $q = null, int $page = 1, int $perPage = 50): array
    {
        $search = trim((string) ($q ?? ''));
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Bank WITH (NOLOCK)'))
            ->selectRaw('B20Bank.Id AS id, B20Bank.Name AS name')
            ->where('B20Bank.IsGroup', 0)
            ->where('B20Bank.IsActive', 1);

        if ($search !== '') {
            $query->where(function ($q2) use ($search): void {
                $q2->where('B20Bank.Name', 'like', '%'.$search.'%')
                    ->orWhereRaw('CAST(B20Bank.Id AS NVARCHAR(50)) LIKE ?', ['%'.$search.'%']);
            });
        }

        $total = (int) (clone $query)->count();
        $rows = $query
            ->orderBy('B20Bank.Name')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
            ])
            ->all();

        return [
            'items' => $rows,
            'total' => $total,
        ];
    }

    /**
     * AI criteria lookup for quotation review.
     *
     * @return list<array{code: string, name: string, version: string, description: string}>
     */
    public function quotationReviewCriteria(): array
    {
        return app(QuotationReviewService::class)->listCriteria();
    }

    /**
     * Danh sách chức vụ (CVU) từ Bravo B20HrmOther.
     *
     * @return list<array{row_id: string, name: string}>
     */
    public function positions(): array
    {
        return $this->hrmOtherLookup('CVU');
    }

    /**
     * Danh sách trạng thái chứng từ Bravo B00DocStatus.
     *
     * @return list<array{id: int, name: string}>
     */
    public function docStatuses(?string $userLanguage = null): array
    {
        $lang = strtolower(trim((string) ($userLanguage ?? ''))) === 'en' ? 'en' : 'vi';
        $nameCol = $lang === 'en' ? 'DocStatusName_English' : 'DocStatusName';
        $cacheKey = 'lookup:doc_statuses:'.$lang;

        return Cache::remember($cacheKey, self::TTL, function () use ($nameCol) {
            return DB::connection(self::CONNECTION)
                ->table(DB::raw('B00DocStatus WITH (NOLOCK)'))
                ->where('IsGroup', 0)
                ->where('IsActive', 1)
                ->orderBy('DocStatusKey')
                ->selectRaw('DocStatusKey AS id, '.$nameCol.' AS name')
                ->get()
                ->map(static fn ($row) => [
                    'id' => (int) ($row->id ?? 0),
                    'name' => trim((string) ($row->name ?? '')),
                ])
                ->filter(static fn (array $row): bool => $row['id'] >= 0 && $row['name'] !== '')
                ->values()
                ->all();
        });
    }

    /**
     * Danh sách phòng ban từ Bravo B20Dept.
     *
     * @return list<array{id: int, name: string}>
     */
    public function departments(): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Dept WITH (NOLOCK)'))
            ->select('Id', 'Name')
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->orderBy('Name')
            ->get()
            ->map(static fn ($row) => [
                'id' => (int) $row->Id,
                'name' => (string) $row->Name,
            ])
            ->all();
    }

    /**
     * Danh sách quốc gia / xuất xứ (ISO 3166-1 alpha-2) qua Symfony Intl.
     *
     * @return list<array{code: string, name: string}>
     */
    public function origins(?string $userLanguage = null): array
    {
        $locale = $this->resolveIntlLocale($userLanguage);
        $cacheKey = 'lookup:origins:'.$locale;

        return Cache::remember($cacheKey, self::TTL, function () use ($locale): array {
            $items = [];
            foreach ($this->countryNames($locale) as $code => $name) {
                $items[] = [
                    'code' => (string) $code,
                    'name' => (string) $name,
                ];
            }

            usort($items, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

            return $items;
        });
    }

    public function originName(?string $code, ?string $userLanguage = null): ?string
    {
        $normalized = strtoupper(trim((string) $code));
        if ($normalized === '') {
            return null;
        }

        $locale = $this->resolveIntlLocale($userLanguage);
        if (! extension_loaded('intl')) {
            return $this->countryNames($locale)[$normalized] ?? null;
        }

        return Countries::exists($normalized) ? Countries::getName($normalized, $locale) : null;
    }

    /** @return array<string, string> */
    private function countryNames(string $locale): array
    {
        if (extension_loaded('intl')) {
            return Countries::getNames($locale);
        }

        // Symfony ships complete country names for vi and en. Read them without ICU locale fallback or sorting.
        if (! isset($this->bundledCountryNames[$locale])) {
            $bundle = (new PhpBundleReader)->read(Intl::getDataDirectory().'/'.Intl::REGION_DIR, $locale);
            $this->bundledCountryNames[$locale] = Countries::withUserAssigned()
                ? $bundle['Names'] + ($bundle['UserAssignedNames'] ?? [])
                : $bundle['Names'];
        }

        return $this->bundledCountryNames[$locale];
    }

    /**
     * Danh sách quốc tịch từ Bravo B20HrmOther.
     *
     * @return list<array{row_id: string, name: string}>
     */
    public function nationalities(): array
    {
        return $this->hrmOtherLookup('Nation');
    }

    /**
     * Danh sách dân tộc từ Bravo B20HrmOther.
     *
     * @return list<array{row_id: string, name: string}>
     */
    public function ethnicities(): array
    {
        return $this->hrmOtherLookup('Ethnicity');
    }

    /**
     * Danh sách trình độ văn hóa từ Bravo B20HrmOther.
     *
     * @return list<array{row_id: string, name: string}>
     */
    public function educationalAttainments(): array
    {
        return $this->hrmOtherLookup('TDVH');
    }

    /**
     * Danh sách tình trạng hôn nhân từ Bravo B20Class.
     *
     * @return list<array{code: string, name: string}>
     */
    public function maritalStatuses(?string $userLanguage = null): array
    {
        return $this->b20ClassByParentCode('MarriageStatus', $userLanguage);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    private function b20ClassByParentCode(string $parentCode, ?string $userLanguage = null): array
    {
        $nameExpr = $this->resolveB20ClassNameExpression($userLanguage);

        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Class WITH (NOLOCK)'))
            ->selectRaw("Code AS code, {$nameExpr} AS name")
            ->where('ParentCode', $parentCode)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->orderByRaw($nameExpr)
            ->get()
            ->map(static fn ($row) => [
                'code' => trim((string) $row->code),
                'name' => trim((string) $row->name),
            ])
            ->filter(static fn (array $row): bool => $row['code'] !== '' && $row['name'] !== '')
            ->values()
            ->all();
    }

    private function resolveIntlLocale(?string $userLanguage = null): string
    {
        $lang = strtolower(trim((string) ($userLanguage ?? app()->getLocale())));

        return $lang === 'en' ? 'en' : 'vi';
    }

    private function resolveB20ClassNameExpression(?string $userLanguage = null): string
    {
        $lang = strtolower(trim((string) ($userLanguage ?? app()->getLocale()))) === 'en' ? 'en' : 'vi';

        if ($lang === 'en') {
            return "COALESCE(NULLIF(LTRIM(RTRIM(B20Class.Name_English)), ''), LTRIM(RTRIM(B20Class.Name)))";
        }

        return 'LTRIM(RTRIM(B20Class.Name))';
    }

    /**
     * @return list<array{row_id: string, name: string}>
     */
    private function hrmOtherLookup(string $type): array
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B20HrmOther WITH (NOLOCK)'))
            ->select('RowId', 'Name')
            ->where('Type', $type)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->orderBy('Name')
            ->get()
            ->map(static fn ($row) => [
                'row_id' => (string) $row->RowId,
                'name' => (string) $row->Name,
            ])
            ->all();
    }
}
