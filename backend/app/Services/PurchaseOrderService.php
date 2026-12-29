<?php

namespace App\Services;

use App\Models\QuotationStatus;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Đơn đặt hàng mua (PO) trên Bravo: B30BizDoc DocCode = 'PO' + B30BizDocDetailPO + B30BizDocPayment. */
class PurchaseOrderService
{
    private const CONNECTION = 'bravo';

    private const COUNT_TTL = 60;

    private const MIN_SEARCH_LEN = 2;

    private const MAX_ITEMS = 500;

    private const LOOKUP_LIMIT = 50;

    /** Mỗi dòng tối đa 1.000 tỷ, để tổng 500 dòng không tràn cột tiền decimal(18,2) của Bravo. */
    private const MAX_LINE_AMOUNT = 1e12;

    private const STATUS_DRAFT = 0;

    private const STATUS_FINAL = 4;

    public function __construct(
        private readonly LookupService $lookupService,
        private readonly CurrencyService $currencyService,
    ) {}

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
        string $userLanguage = 'vi',
    ): array {
        $lang = strtolower(trim($userLanguage)) === 'en' ? 'en' : 'vi';
        $colSql = self::headerColumns($lang);
        $query = self::headerQuery();

        if ($search !== null && mb_strlen($search) >= self::MIN_SEARCH_LEN) {
            $query->where(function ($q) use ($colSql, $search): void {
                foreach (['doc_no', 'description', 'supplier_name'] as $key) {
                    $q->orWhereRaw('('.$colSql[$key].') LIKE ?', ['%'.$search.'%']);
                }
            });
        }

        PrDocumentService::applyAgGridFilters($query, $filters, $colSql);

        $countKey = 'purchase_orders:count:'.md5(serialize([$search, $filters, $lang]));
        $total = (int) Cache::remember($countKey, self::COUNT_TTL, fn () => (clone $query)->count());

        $order = $order === 'desc' ? 'desc' : 'asc';
        if ($sort !== null && isset($colSql[$sort])) {
            $query->orderByRaw($colSql[$sort].' '.$order);
        } else {
            $query->orderByRaw(QuotationStatus::bravoDocStatusOrderSql('h.DocStatus').', h.DocDate DESC, h.DocNo DESC');
        }

        $rows = $query->selectRaw(self::selectSql($colSql))
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return [
            'items' => $rows->map(fn ($r) => (array) $r)->all(),
            'total' => $total,
        ];
    }

    /**
     * @return list<array<string, mixed>>|null null khi không có PO này
     */
    public function items(string $bizDocId): ?array
    {
        $db = DB::connection(self::CONNECTION);
        $exists = $db->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', 'PO')
            ->where('IsActive', 1)
            ->where('BizDocId', $bizDocId)
            ->exists();
        if (! $exists) {
            return null;
        }

        return $db->table(DB::raw('B30BizDocDetailPO AS d WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Item AS i WITH (NOLOCK)'), 'd.ItemId', '=', 'i.Id')
            ->leftJoin(DB::raw('B20Product AS p WITH (NOLOCK)'), 'd.ProductId', '=', 'p.Id')
            ->leftJoin(DB::raw('B20Employee AS e WITH (NOLOCK)'), 'p.EmployeeId', '=', 'e.Id')
            ->leftJoin(DB::raw('B20Tax AS tx WITH (NOLOCK)'), 'd.TaxCode', '=', 'tx.Code')
            // "Lựa chọn NCC": dòng phiếu QC mà dòng PO được tạo từ đó.
            ->leftJoin(DB::raw('B30BizDocDetail AS qd WITH (NOLOCK)'), 'd.RowId_QC', '=', 'qd.RowId')
            ->leftJoin(DB::raw('B30BizDoc AS qh WITH (NOLOCK)'), 'qd.BizDocId', '=', 'qh.BizDocId')
            ->leftJoin(DB::raw('B30BizDoc AS prh WITH (NOLOCK)'), 'd.BizDocId_PR', '=', 'prh.BizDocId')
            ->where('d.BizDocId', $bizDocId)
            ->where('d.IsActive', 1)
            ->orderBy('d.BuiltinOrder')
            ->limit(self::MAX_ITEMS)
            ->selectRaw("
                CAST(d.RowId AS NVARCHAR(64)) AS row_id,
                i.Code                        AS item_code,
                COALESCE(NULLIF(d.Description, ''), i.Name) AS item_name,
                d.Unit                        AS unit,
                d.EstimatedTimeDelivery       AS estimated_time_delivery,
                d.Quantity                    AS quantity,
                d.OriginalUnitCost            AS unit_cost,
                d.OriginalAmount              AS amount,
                d.TaxCode                     AS tax_code,
                tx.Rate                       AS tax_rate,
                qh.DocNo                      AS qc_doc_no,
                prh.DocNo                     AS pr_doc_no,
                d.OriginalAmount3             AS amount3,
                d.TransferedQuantity          AS transfered_quantity,
                e.Name                        AS sales_employee_name,
                p.Name                        AS project_name,
                p.FileNo                      AS contract_no,
                d.Specifications              AS specifications,
                d.Remark                      AS remark
            ")
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * Header + dòng chi tiết + điều khoản thanh toán của một PO.
     *
     * @return array<string, mixed>|null
     */
    public function show(string $bizDocId, string $userLanguage = 'vi'): ?array
    {
        $lang = strtolower(trim($userLanguage)) === 'en' ? 'en' : 'vi';
        // Mã + tên hiển thị như form Bravo ("0107020834 : CÔNG TY ...", "1: Đơn đặt hàng").
        $codeName = static fn (string $code, string $name): string => "CASE WHEN ISNULL({$code}, '') = '' THEN {$name} ELSE CONCAT({$code}, ': ', {$name}) END";
        $colSql = self::headerColumns($lang) + [
            'employee_label' => $codeName('e.Code', 'e.Name'),
            'order_type' => $codeName('CAST(h.OrderTypeId AS NVARCHAR(10))', 'ot.Name'),
            'supplier_label' => $codeName('c.Code', 'c.Name'),
            'address' => 'h.Address',
            'parent_doc_no' => 'ph.DocNo',
            'ship_via' => 'sv.Name',
            'freight_terms' => 'ft.Name',
            'fob_point' => 'fob.Name',
            'purchase_type_label' => $codeName('h.TransType', 'lmh.Name'),
            'handover_date' => 'h.HandoverDate',
            'closed' => 'CAST(ISNULL(h.Closed, 0) AS INT)',
        ];

        $classJoin = static function (string $alias, string $column, string $parent) {
            return [DB::raw("B20Class AS {$alias} WITH (NOLOCK)"), function ($j) use ($alias, $column, $parent): void {
                $j->on($column, '=', "{$alias}.Code")->where("{$alias}.ParentCode", '=', $parent);
            }];
        };

        $row = self::headerQuery()
            ->leftJoin(DB::raw('B20OrderType AS ot WITH (NOLOCK)'), 'h.OrderTypeId', '=', 'ot.Id')
            ->leftJoin(DB::raw('B30BizDoc AS ph WITH (NOLOCK)'), 'h.ParentBizDocId', '=', 'ph.BizDocId')
            ->leftJoin(...$classJoin('sv', 'h.ShipViaCode', 'SHIP_VIA'))
            ->leftJoin(...$classJoin('ft', 'h.FreightTermsCode', 'FREIGHT_TERMS'))
            ->leftJoin(...$classJoin('fob', 'h.FobPointCode', 'FOB_POINT'))
            ->where('h.BizDocId', $bizDocId)
            ->selectRaw(self::selectSql($colSql))
            ->first();
        if ($row === null) {
            return null;
        }

        $data = (array) $row;
        $data['items'] = $this->items($bizDocId) ?? [];
        $data['payments'] = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDocPayment WITH (NOLOCK)'))
            ->where('BizDocId', $bizDocId)
            ->where('IsActive', 1)
            ->orderBy('BuiltinOrder')
            ->selectRaw('
                CAST(RowId AS NVARCHAR(64)) AS row_id,
                Description                 AS description,
                PaymentPercent * 100        AS payment_percent,
                OriginalAmount              AS amount,
                EstimatedPaymentDate        AS estimated_payment_date
            ')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
        $data['attachments'] = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDocAtchFile WITH (NOLOCK)'))
            ->where('BizDocId', $bizDocId)
            ->where('IsActive', 1)
            ->orderBy('BuiltinOrder')
            ->selectRaw('CAST(RowId AS NVARCHAR(64)) AS row_id, FileName AS file_name, FileURL AS file_url, Remark AS remark')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        return $data;
    }

    /**
     * Dữ liệu cho form tạo mới, trừ các danh mục lớn (NCC, vật tư, dự án) tìm theo từ khóa.
     *
     * @return array<string, mixed>
     */
    public function createOptions(string $username, string $lang): array
    {
        $db = DB::connection(self::CONNECTION);
        $decimals = $db->table('B20Currency')->where('IsActive', 1)->pluck('DecimalRound', 'Code')
            ->mapWithKeys(static fn ($v, $k): array => [trim((string) $k) => (int) $v]);

        return [
            'doc_no' => $this->nextDocNo(),
            'employee_label' => $this->bravoUser($username)?->label,
            'order_types' => $db->table('B20OrderType')->where('IsActive', 1)->orderBy('Id')
                ->get(['Id as id', 'Name as name'])
                ->map(static fn ($r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])->all(),
            'purchase_types' => $this->lookupService->purchaseTypes($lang),
            'payment_terms' => $this->lookupService->paymentTerms($lang),
            'ship_via' => $this->lookupService->shipVia($lang),
            'freight_terms' => $this->lookupService->freightTerms($lang),
            'fob_points' => $this->lookupService->fobPoint($lang),
            'currencies' => array_map(static fn (array $c): array => [
                'code' => $c['code'],
                'exchange_rate' => $c['code'] === 'VND' ? 1.0 : $c['amount'],
                'decimals' => $decimals[$c['code']] ?? 2,
            ], $this->currencyService->lookupActive()),
            'taxes' => $db->table('B20Tax')->where('IsGroup', 0)->where('IsActive', 1)->orderBy('Code')
                ->get(['Code', 'Name', 'Rate', 'PriceIncludeTax'])
                ->map(static fn ($r): array => [
                    'code' => trim((string) $r->Code),
                    'name' => trim((string) $r->Name),
                    'rate' => (float) $r->Rate,
                    'price_include_tax' => (bool) $r->PriceIncludeTax,
                ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function searchSuppliers(string $search): array
    {
        return self::searchByCodeOrName(
            DB::connection(self::CONNECTION)->table(DB::raw('B20Customer AS t WITH (NOLOCK)')),
            $search,
        )->get(['t.Id as id', 't.Code as code', 't.Name as name', 't.Address as address'])
            ->map(static fn ($r): array => ['id' => (int) $r->id] + array_map('trim', array_map('strval', (array) $r)))
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public function searchProjects(string $search): array
    {
        return self::searchByCodeOrName(
            DB::connection(self::CONNECTION)->table(DB::raw('B20Product AS t WITH (NOLOCK)'))
                ->leftJoin(DB::raw('B20Employee AS e WITH (NOLOCK)'), 't.EmployeeId', '=', 'e.Id'),
            $search,
            't.FileNo',
        )->get(['t.Id as id', 't.Code as code', 't.Name as name', 't.FileNo as contract_no', 'e.Name as sales_employee_name'])
            ->map(static fn ($r): array => ['id' => (int) $r->id] + array_map('trim', array_map('strval', (array) $r)))
            ->all();
    }

    private static function searchByCodeOrName(Builder $query, string $search, ?string $extraColumn = null): Builder
    {
        return $query->where('t.IsGroup', 0)
            ->where('t.IsActive', 1)
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search, $extraColumn): void {
                foreach (array_filter(['t.Code', 't.Name', $extraColumn]) as $column) {
                    $w->orWhere($column, 'like', '%'.$search.'%');
                }
            }))
            ->orderBy('t.Name')
            ->limit(self::LOOKUP_LIMIT);
    }

    /** Số tiếp theo trong tháng của ngày chứng từ, định dạng Bravo cho PO: POmm/yy-###. */
    public function nextDocNo(?string $docDate = null): string
    {
        $prefix = Carbon::parse($docDate ?? 'today')->format('\P\Om/y-');
        $max = (int) DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', 'PO')
            ->where('IsActive', 1)
            ->where('DocNo', 'like', $prefix.'%')
            ->selectRaw('MAX(TRY_CONVERT(INT, SUBSTRING(DocNo, ?, 9))) AS n', [strlen($prefix) + 1])
            ->value('n');

        return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $data  dữ liệu đã qua StorePurchaseOrderRequest
     * @return array{biz_doc_id: string, doc_no: string}
     */
    public function store(array $data, string $username): array
    {
        $user = $this->bravoUser($username);
        if ($user === null) {
            throw ValidationException::withMessages(['employee' => [__('api.purchase_order.employee_missing')]]);
        }

        $db = DB::connection(self::CONNECTION);
        $this->assertAllExist('B20Item', array_column($data['items'], 'item_id'), 'item_not_found');
        $this->assertAllExist('B20Product', array_filter(array_column($data['items'], 'product_id')), 'project_not_found');

        $taxes = $db->table('B20Tax')->where('IsGroup', 0)->where('IsActive', 1)
            ->get(['Code', 'Rate', 'PriceIncludeTax'])
            ->keyBy(static fn ($r): string => trim((string) $r->Code));
        $exchangeRate = $data['currency_code'] === 'VND' ? 1.0 : (float) $data['exchange_rate'];
        $decimals = (int) $db->table('B20Currency')->where('Code', $data['currency_code'])->value('DecimalRound');

        $audit = ['CreatedBy' => (int) $user->id, 'ModifiedBy' => (int) $user->id];
        $totals = array_fill_keys(['OriginalAmount', 'OriginalAmount3', 'Amount', 'Amount3'], 0.0);
        $lines = [];
        foreach (array_values($data['items']) as $i => $item) {
            $taxCode = $item['tax_code'] ?? null;
            if ($taxCode !== null && ! isset($taxes[$taxCode])) {
                throw ValidationException::withMessages(['items' => [__('api.purchase_order.tax_not_found')]]);
            }
            $amounts = self::lineAmounts(
                (float) $item['quantity'],
                (float) $item['unit_cost'],
                $taxCode === null ? 0.0 : (float) $taxes[$taxCode]->Rate,
                $taxCode !== null && (bool) $taxes[$taxCode]->PriceIncludeTax,
                $decimals,
                $exchangeRate,
            );
            if (max($amounts) > self::MAX_LINE_AMOUNT) {
                throw ValidationException::withMessages(['items' => [__('api.purchase_order.amount_too_large')]]);
            }
            foreach ($totals as $key => $sum) {
                $totals[$key] = round($sum + $amounts[$key], 2);
            }
            $lines[] = $amounts + $audit + [
                'BuiltinOrder' => $i + 1,
                'DocDate' => $data['doc_date'],
                'CustomerId' => $data['customer_id'],
                'ItemId' => $item['item_id'],
                'Description' => $item['item_name'] ?? '',
                'Unit' => $item['unit'],
                'EstimatedTimeDelivery' => $item['estimated_time_delivery'] ?? null,
                'Quantity' => $item['quantity'],
                'Quantity9' => $item['quantity'],
                'OriginalUnitCost' => $item['unit_cost'],
                'TaxCode' => $taxCode,
                'ProductId' => $item['product_id'] ?? null,
                'Specifications' => $item['specifications'] ?? null,
                'Remark' => $item['remark'] ?? '',
            ];
        }
        $total = round($totals['OriginalAmount'] + $totals['OriginalAmount3'], 2);
        $baseTotal = round($totals['Amount'] + $totals['Amount3'], 2);

        $header = $audit + [
            'BranchCode' => 'A01',
            'DocCode' => 'PO',
            'DocDate' => $data['doc_date'],
            'DocStatus' => $data['draft'] ? self::STATUS_DRAFT : self::STATUS_FINAL,
            'OrderTypeId' => $data['order_type_id'],
            'TransType' => $data['purchase_type'],
            'CustomerId' => $data['customer_id'],
            'CustomerId1' => $data['purchase_type'] === '1' ? $data['internal_unit_id'] : null,
            'EmployeeId' => (int) $user->employee_id,
            'Address' => $data['address'] ?? '',
            'Description' => $data['description'] ?? '',
            'CurrencyCode' => $data['currency_code'],
            'ExchangeRate' => $exchangeRate,
            'ExchangeRateType' => 2,
            'PaymentTermsCode' => $data['payment_terms_code'] ?? '',
            'ShipViaCode' => $data['ship_via_code'] ?? '',
            'FreightTermsCode' => $data['freight_terms_code'] ?? '',
            'FobPointCode' => $data['fob_point_code'] ?? '',
            'PortOfLoading' => $data['delivery_location'] ?? '',
            'LinkFile' => $data['link_file'] ?? null,
            'HandoverDate' => $data['handover_date'] ?? null,
            'Closed' => $data['closed'] ?? false,
            'TotalOriginalAmount0' => $totals['OriginalAmount'],
            'TotalOriginalAmount3' => $totals['OriginalAmount3'],
            'TotalOriginalAmount' => $total,
            'TotalAmount0' => $totals['Amount'],
            'TotalAmount3' => $totals['Amount3'],
            'TotalAmount' => $baseTotal,
        ];

        $payments = [];
        foreach (array_values($data['payments'] ?? []) as $i => $payment) {
            $fraction = (float) $payment['payment_percent'] / 100;
            $payments[] = $audit + [
                'BuiltinOrder' => $i + 1,
                'Description' => $payment['description'],
                'PaymentPercent' => $fraction,
                'OriginalAmount' => self::roundMoney($total * $fraction, $decimals),
                'Amount' => self::roundMoney($baseTotal * $fraction, 0),
                'EstimatedPaymentDate' => $payment['estimated_payment_date'] ?? null,
            ];
        }

        // shortcut: khóa này chỉ chặn trùng số giữa các lượt lưu từ PMSX; người dùng Bravo lưu đúng lúc đó vẫn có thể
        // trùng (Bravo không có ràng buộc duy nhất). Chuyển sang usp_B30BizDoc_DefaultDocNo nếu bị trùng thật.
        try {
            return Cache::lock('purchase_orders:store', 60)->block(10, fn (): array => $db->transaction(
                fn (): array => $this->insertOrder($data['doc_no'] ?? null, $header, $lines, $payments)
            ));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['doc_no' => [__('api.purchase_order.busy')]]);
        }
    }

    /**
     * Công thức của Bravo (trigger DML_B30BizDocDetailPO_Update_Amount, chỉ chạy khi UPDATE nên khi tạo phải tự tính).
     *
     * @return array<string, float>
     */
    public static function lineAmounts(
        float $quantity,
        float $unitCost,
        float $taxRate,
        bool $priceIncludesTax,
        int $decimals,
        float $exchangeRate,
    ): array {
        $gross = $quantity * $unitCost;
        $net = $priceIncludesTax ? $gross / (1 + $taxRate) : $gross;
        $original = [
            'OriginalAmount9' => self::roundMoney($gross, $decimals),
            'OriginalAmount' => self::roundMoney($net, $decimals),
            'OriginalAmount3' => self::roundMoney($net * $taxRate, $decimals),
        ];

        return $original + [
            'UnitCost' => self::roundMoney($unitCost * $exchangeRate, 5),
            'Amount9' => self::roundMoney($original['OriginalAmount9'] * $exchangeRate, 0),
            'Amount' => self::roundMoney($original['OriginalAmount'] * $exchangeRate, 0),
            'Amount3' => self::roundMoney($original['OriginalAmount3'] * $exchangeRate, 0),
        ];
    }

    /** Bỏ nhiễu số thực trước khi làm tròn (2237310391,635 lưu thành ...,63499) để khớp ROUND trên decimal của Bravo. */
    private static function roundMoney(float $value, int $decimals): float
    {
        return round((float) sprintf('%.15G', $value), $decimals);
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $payments
     * @return array{biz_doc_id: string, doc_no: string}
     */
    private function insertOrder(?string $docNo, array $header, array $lines, array $payments): array
    {
        $db = DB::connection(self::CONNECTION);
        $docNo ??= $this->nextDocNo($header['DocDate']);
        $find = fn () => $db->table('B30BizDoc')->where('DocCode', 'PO')->where('IsActive', 1)->where('DocNo', $docNo);
        if ($find()->exists()) {
            throw ValidationException::withMessages(['doc_no' => [__('api.purchase_order.doc_no_exists')]]);
        }

        // BizDocId và RowId do trigger của Bravo sinh khi INSERT.
        $db->table('B30BizDoc')->insert(['DocNo' => $docNo] + $header);
        $bizDocId = trim((string) $find()->where('CreatedBy', $header['CreatedBy'])->orderByDesc('Id')->value('BizDocId'));
        if ($bizDocId === '') {
            throw new \RuntimeException("Bravo did not generate a BizDocId for PO {$docNo}");
        }

        foreach ($lines as $line) {
            $db->table('B30BizDocDetailPO')->insert(['BizDocId' => $bizDocId] + $line);
        }
        foreach ($payments as $payment) {
            $db->table('B30BizDocPayment')->insert(['BizDocId' => $bizDocId] + $payment);
        }

        return ['biz_doc_id' => $bizDocId, 'doc_no' => $docNo];
    }

    /** @param  array<int, int|string>  $ids */
    private function assertAllExist(string $table, array $ids, string $error): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $found = $ids === [] ? 0 : DB::connection(self::CONNECTION)->table($table)
            ->whereIn('Id', $ids)->where('IsGroup', 0)->where('IsActive', 1)->count();
        if ($found !== count($ids)) {
            throw ValidationException::withMessages(['items' => [__('api.purchase_order.'.$error)]]);
        }
    }

    /** Tài khoản Bravo của người đang đăng nhập: id (CreatedBy), employee_id và nhãn "mã: tên". */
    private function bravoUser(string $username): ?object
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B00UserList AS u WITH (NOLOCK)'))
            ->join(DB::raw('B20Employee AS e WITH (NOLOCK)'), 'u.EmployeeId', '=', 'e.Id')
            ->where('u.IsGroup', 0)
            ->where('u.UserName', $username)
            ->selectRaw("u.Id AS id, e.Id AS employee_id, CONCAT(e.Code, ': ', e.Name) AS label")
            ->first();
    }

    /** @return array<string, string> alias => SQL expression (whitelist cho sort/filter) */
    private static function headerColumns(string $lang): array
    {
        return [
            'status' => $lang === 'en' ? 's.DocStatusName_English' : 's.DocStatusName',
            'doc_no' => 'h.DocNo',
            'doc_date' => 'h.DocDate',
            'description' => 'h.Description',
            'supplier_name' => 'c.Name',
            'total_amount0' => 'h.TotalAmount0',
            'total_amount3' => 'h.TotalAmount3',
            'total_amount' => 'h.TotalAmount',
            'currency_code' => 'h.CurrencyCode',
            'exchange_rate' => 'h.ExchangeRate',
            'purchase_type' => 'lmh.Name',
            'link_file' => 'h.LinkFile',
            'internal_unit' => 'c1.Name',
            'delivery_location' => 'h.PortOfLoading',
            'payment_terms' => 'pt.Name',
            'employee_name' => 'e.Name',
        ];
    }

    private static function headerQuery(): Builder
    {
        return DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc AS h WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B00DocStatus AS s WITH (NOLOCK)'), 'h.DocStatus', '=', 's.DocStatusKey')
            ->leftJoin(DB::raw('B20Customer AS c WITH (NOLOCK)'), 'h.CustomerId', '=', 'c.Id')
            ->leftJoin(DB::raw('B20Customer AS c1 WITH (NOLOCK)'), 'h.CustomerId1', '=', 'c1.Id')
            ->leftJoin(DB::raw('B20Employee AS e WITH (NOLOCK)'), 'h.EmployeeId', '=', 'e.Id')
            // Same lookups vB30BizDoc_Explore uses for "Loại mua hàng" / "Phương thức thanh toán".
            ->leftJoin(DB::raw('B20Class AS lmh WITH (NOLOCK)'), function ($j): void {
                $j->on('h.TransType', '=', 'lmh.Code')->where('lmh.ParentCode', '=', 'TransType_PO');
            })
            ->leftJoin(DB::raw('B20Class AS pt WITH (NOLOCK)'), function ($j): void {
                $j->on('h.PaymentTermsCode', '=', 'pt.Code')->where('pt.ParentCode', '=', 'PAYMENT_TERMS');
            })
            ->where('h.DocCode', '=', 'PO')
            ->where('h.IsActive', '=', 1);
    }

    /** @param  array<string, string>  $colSql */
    private static function selectSql(array $colSql): string
    {
        $select = ['CAST(h.BizDocId AS NVARCHAR(64)) AS biz_doc_id'];
        foreach ($colSql as $alias => $sql) {
            $select[] = "{$sql} AS {$alias}";
        }

        return implode(', ', $select);
    }
}
