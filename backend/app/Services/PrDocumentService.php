<?php

namespace App\Services;

use App\Models\QuotationStatus;
use App\Models\User;
use App\Notifications\PrDocument\PrDocumentReadyNotification;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Repositories\QuoteManagement\QuotationReviewRepository;
use App\Repositories\RequestInquiryRepository;
use App\Repositories\UserRepository;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Support\MailRecipients;
use App\Support\PrDocumentType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PrDocumentService
{
    public const LOG_CONTEXT_BIZ_DOC_ID = 'pr_document_biz_doc_id';

    public const LOG_CONTEXT_UNIQUE_ID = 'mail_unique_id';

    private const CONNECTION = 'bravo';

    private const COUNT_TTL = 60;

    private const MAX_SEARCH_COLS = 8;

    private const MIN_SEARCH_LEN = 2;

    private const DOC_CODE = 'PR';

    private const BRANCH_CODE = 'A01';

    public function __construct(
        private readonly RequestInquiryRepository $repository,
        private readonly MailService $mailService,
        private readonly UserRepository $userRepository,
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
        PrDocumentType $type = PrDocumentType::Inquiry,
    ): array {
        $lang = strtolower(trim($userLanguage)) === 'en' ? 'en' : 'vi';
        $statusCol = $lang === 'en'
            ? 'B00DocStatus.DocStatusName_English'
            : 'B00DocStatus.DocStatusName';
        $colSql = [
            'biz_doc_id' => 'v.BizDocId',
            'doc_no' => 'v.DocNo',
            'doc_date' => 'v.DocDate',
            'status' => $statusCol,
            'customer_name' => 'v.CustomerName',
            'employee_name' => 'v.EmployeeName',
        ];
        $allowedSortKeys = array_keys($colSql);
        $flagCol = 'v.'.$type->bravoColumn();

        $query = DB::connection(self::CONNECTION)
            // vB30BizDoc_Explore returns identical duplicate rows per doc; DISTINCT on the columns we use collapses them.
            ->table(DB::raw("(SELECT DISTINCT BizDocId, DocNo, DocDate, DocStatus, CustomerName, EmployeeName, DocCode, IsActive, {$type->bravoColumn()}
                FROM vB30BizDoc_Explore WITH (NOLOCK)) AS v"))
            ->leftJoin(DB::raw('B00DocStatus WITH (NOLOCK)'), 'v.DocStatus', '=', 'B00DocStatus.DocStatusKey')
            ->where('v.DocCode', '=', 'PR')
            ->where($flagCol, '=', 1)
            ->where('v.IsActive', '=', 1)
            ->selectRaw("
                CAST(v.BizDocId AS NVARCHAR(64)) AS biz_doc_id,
                v.DocNo                          AS doc_no,
                v.DocDate                        AS doc_date,
                {$statusCol}                     AS status,
                v.CustomerName                   AS customer_name,
                v.EmployeeName                   AS employee_name
            ");

        if ($search !== null && mb_strlen($search) >= self::MIN_SEARCH_LEN) {
            $kw = $search;
            $keys = array_slice(array_values(array_filter(
                ['doc_no', 'status', 'customer_name', 'employee_name'],
                fn (string $k) => isset($colSql[$k])
            )), 0, self::MAX_SEARCH_COLS);

            $query->where(function ($q) use ($keys, $colSql, $kw): void {
                foreach ($keys as $key) {
                    $q->orWhereRaw('('.$colSql[$key].') LIKE ?', ['%'.$kw.'%']);
                }
            });
        }

        $this->applyAgGridFilters($query, $filters, $colSql);

        $countKey = 'pr_documents:count:'.md5(serialize([$type->value, $search, $filters, $lang]));
        $total = (int) Cache::remember($countKey, self::COUNT_TTL, fn () => (clone $query)->count());

        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
        if ($sort !== null && preg_match('/^[A-Za-z0-9_]+$/', $sort) && in_array($sort, $allowedSortKeys, true)) {
            $query->orderByRaw($colSql[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw(QuotationStatus::bravoDocStatusOrderSql('v.DocStatus').', v.DocDate DESC, v.DocNo DESC');
        }

        $offset = ($page - 1) * $perPage;
        $rows = $query->offset($offset)->limit($perPage)->get();

        return [
            'items' => $rows->map(fn ($r) => (array) $r)->all(),
            'total' => $total,
        ];
    }

    /**
     * Thông tin header yêu cầu hỏi hàng từ B30BizDoc (+ join khách hàng / trạng thái / bộ phận; nhân viên resolve username: name).
     *
     * @return array<string, mixed>|null
     */
    public function show(string $bizDocKey, string $userLanguage = 'vi', PrDocumentType $type = PrDocumentType::Inquiry): ?array
    {
        $bizDocId = $this->resolveBizDocId($bizDocKey);
        if ($bizDocId === null) {
            return null;
        }

        $lang = strtolower(trim($userLanguage)) === 'en' ? 'en' : 'vi';
        $statusCol = $lang === 'en'
            ? 'B00DocStatus.DocStatusName_English'
            : 'B00DocStatus.DocStatusName';
        $deptNameCol = $lang === 'en' ? 'B20Dept.Name2' : 'B20Dept.Name';
        $flagCol = 'v.'.$type->bravoColumn();

        $row = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc AS v WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Customer WITH (NOLOCK)'), 'v.CustomerId', '=', 'B20Customer.Id')
            ->leftJoin(DB::raw('B00DocStatus WITH (NOLOCK)'), 'v.DocStatus', '=', 'B00DocStatus.DocStatusKey')
            ->leftJoin(DB::raw('B20Dept WITH (NOLOCK)'), 'v.DeptId', '=', 'B20Dept.Id')
            ->where('v.DocCode', '=', 'PR')
            ->where($flagCol, '=', 1)
            ->where('v.IsActive', '=', 1)
            ->whereRaw('CAST(v.BizDocId AS NVARCHAR(64)) = ?', [$bizDocId])
            ->selectRaw("
                CAST(v.BizDocId AS NVARCHAR(64)) AS biz_doc_id,
                v.DocNo                          AS doc_no,
                v.DocDate                        AS doc_date,
                B20Customer.Name                 AS customer_name,
                CAST(v.EmployeeId AS NVARCHAR(64)) AS employee_id,
                CAST(v.PurEmployeeId AS NVARCHAR(50)) AS pur_employee_id,
                CAST(v.PurHH AS INT)             AS pur_hh,
                CAST(v.PurTT AS INT)             AS pur_tt,
                CAST(v.PurNL AS INT)             AS pur_nl,
                {$statusCol}                     AS status,
                v.Address                        AS address,
                v.PortOfLoading                  AS port_of_loading,
                {$deptNameCol}                   AS dept_name,
                v.Description                    AS description
            ")
            ->first();

        if ($row === null) {
            return null;
        }

        $data = (array) $row;
        $employeeIds = self::splitEmployeeIds(isset($data['employee_id']) ? (string) $data['employee_id'] : null);
        $purEmployeeIds = self::splitEmployeeIds(isset($data['pur_employee_id']) ? (string) $data['pur_employee_id'] : null);
        $lookup = $this->repository->usernameAndNameByEmployeeIds(array_values(array_unique(array_merge($employeeIds, $purEmployeeIds))));

        $data['employee_name'] = self::formatEmployeeDisplayLabels($employeeIds, $lookup);
        $data['purchase_officer_name'] = self::formatEmployeeDisplayLabels($purEmployeeIds, $lookup);
        $data['pur_hh'] = self::normalizeFlag($data['pur_hh'] ?? 0);
        $data['pur_tt'] = self::normalizeFlag($data['pur_tt'] ?? 0);
        $data['pur_nl'] = self::normalizeFlag($data['pur_nl'] ?? 0);
        unset($data['employee_id'], $data['pur_employee_id']);

        $rowIds = $this->repository->activeRowIds($bizDocId);
        $selected = $this->selectedQuoteFields($rowIds);
        $data['selected_lines'] = count($selected).'/'.count($rowIds);
        $data['input_total_amount'] = $selected === [] ? null : round(array_sum(array_column($selected, 'selected_total_amount')), 2);

        return $data;
    }

    /**
     * Tạo chứng từ PR trên Bravo (B30BizDoc + B30BizDocDetail) và upsert request_inquiries.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function store(array $payload, string $userLanguage = 'vi', PrDocumentType $type = PrDocumentType::Inquiry): array
    {
        $customerId = (int) ($payload['customer_id'] ?? 0);
        $customerExists = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->where('Id', $customerId)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->exists();

        if (! $customerExists) {
            throw ValidationException::withMessages([
                'customer_id' => [__('api.request_inquiry.customer_not_found')],
            ]);
        }

        /** @var list<array<string, mixed>> $items */
        $items = array_values(array_filter(
            is_array($payload['items'] ?? null) ? $payload['items'] : [],
            static fn ($row): bool => is_array($row) && (int) ($row['item_id'] ?? 0) > 0 && (float) ($row['quantity9'] ?? 0) > 0
        ));

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => [__('validation.required', ['attribute' => __('validation.attr.request_inquiry.items')])],
            ]);
        }

        $itemIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['item_id'],
            $items
        )));
        $foundItemIds = DB::connection(self::CONNECTION)
            ->table(DB::raw('B20Item WITH (NOLOCK)'))
            ->whereIn('Id', $itemIds)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->pluck('Id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        if (count($foundItemIds) !== count($itemIds)) {
            throw ValidationException::withMessages([
                'items' => [__('api.request_inquiry.item_not_found')],
            ]);
        }

        $now = now();
        $docDateInput = $payload['doc_date'] ?? null;
        $docDate = $docDateInput !== null && trim((string) $docDateInput) !== ''
            ? Carbon::parse($docDateInput)->startOfDay()
            : Carbon::parse($now)->startOfDay();

        $docNo = trim((string) ($payload['doc_no'] ?? ''));
        if ($docNo === '') {
            $docNo = $this->generateNextPrDocNo($docDate);
        } else {
            $exists = DB::connection(self::CONNECTION)
                ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
                ->where('DocCode', self::DOC_CODE)
                ->where($type->bravoColumn(), 1)
                ->where('IsActive', 1)
                ->where('DocNo', $docNo)
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'doc_no' => [__('api.request_inquiry.doc_no_exists')],
                ]);
            }
        }

        $docStatus = (int) ($payload['doc_status'] ?? RequestInquiryRepository::DOC_STATUS_READY);
        $statusExists = DB::connection(self::CONNECTION)
            ->table(DB::raw('B00DocStatus WITH (NOLOCK)'))
            ->where('DocStatusKey', $docStatus)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->exists();
        if (! $statusExists) {
            throw ValidationException::withMessages([
                'doc_status' => [__('api.request_inquiry.doc_status_invalid')],
            ]);
        }

        $employeeId = (int) ($payload['employee_id'] ?? 0);
        if ($employeeId <= 0) {
            $user = auth()->user();
            if ($user instanceof User) {
                $employeeId = (int) ($this->userRepository->bravoResolveEmployeeId((string) $user->username) ?? 0);
            }
        }

        $deptId = (int) ($payload['dept_id'] ?? 0);
        $purEmployeeId = (int) ($payload['pur_employee_id'] ?? 0);

        DB::connection(self::CONNECTION)->table('B30BizDoc')->insert([
            'BranchCode' => self::BRANCH_CODE,
            'DocCode' => self::DOC_CODE,
            'DocNo' => $docNo,
            'DocDate' => $docDate,
            'DocStatus' => $docStatus,
            'IsActive' => 1,
            'CustomerId' => $customerId,
            'Description' => trim((string) ($payload['description'] ?? '')),
            'DeptId' => $deptId > 0 ? $deptId : null,
            'PurEmployeeId' => $purEmployeeId > 0 ? (string) $purEmployeeId : null,
            'EmployeeId' => $employeeId > 0 ? $employeeId : null,
            'PurHH' => $type === PrDocumentType::Inquiry ? 1 : 0,
            'PurTT' => $type === PrDocumentType::Purchase ? 1 : 0,
            'PurNL' => $type === PrDocumentType::Exception ? 1 : 0,
            'Address' => trim((string) ($payload['address'] ?? '')),
            'PortOfLoading' => trim((string) ($payload['port_of_loading'] ?? '')),
        ]);

        $bizDocId = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocNo', $docNo)
            ->where('DocCode', self::DOC_CODE)
            ->where($type->bravoColumn(), 1)
            ->where('IsActive', 1)
            ->value(DB::raw('CAST(BizDocId AS NVARCHAR(64))'));

        if ($bizDocId === null || trim((string) $bizDocId) === '') {
            throw ValidationException::withMessages([
                'doc_no' => [__('api.request_inquiry.create_failed')],
            ]);
        }

        $bizDocId = trim((string) $bizDocId);

        foreach ($items as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $detail = [
                'BizDocId' => $bizDocId,
                'DocDate' => $docDate,
                'ItemId' => (int) $row['item_id'],
                'Unit' => trim((string) ($row['unit'] ?? '')),
                'Quantity9' => (float) $row['quantity9'],
                'Specifications' => trim((string) ($row['specifications'] ?? '')),
                'Remark' => trim((string) ($row['remark'] ?? '')),
                'IsActive' => 1,
                'IsGroup' => 0,
            ];

            if ($productId > 0) {
                $detail['ProductId'] = $productId;
            }

            $estimatedQuotationDate = $row['estimated_quotation_date'] ?? null;
            if ($estimatedQuotationDate !== null && trim((string) $estimatedQuotationDate) !== '') {
                $detail['EstimatedQuotationDate'] = $estimatedQuotationDate;
            }

            $estimatedTimeDelivery = $row['estimated_time_delivery'] ?? null;
            if ($estimatedTimeDelivery !== null && trim((string) $estimatedTimeDelivery) !== '') {
                $detail['EstimatedTimeDelivery'] = $estimatedTimeDelivery;
            }

            if (array_key_exists('current_quantity', $row) && $row['current_quantity'] !== null && $row['current_quantity'] !== '') {
                $detail['CurrentQuantity'] = (float) $row['current_quantity'];
            }

            DB::connection(self::CONNECTION)->table('B30BizDocDetail')->insert($detail);
        }

        $this->repository->firstOrCreate($bizDocId);
        $this->syncDetailsSafely($bizDocId);

        $show = $this->show($bizDocId, $userLanguage);
        if ($show === null) {
            throw ValidationException::withMessages([
                'customer_id' => [__('api.request_inquiry.create_failed')],
            ]);
        }

        return $show;
    }

    public function nextDocNo(?string $docDate = null): string
    {
        $date = $docDate !== null && trim($docDate) !== ''
            ? Carbon::parse($docDate)->startOfDay()
            : Carbon::now()->startOfDay();

        return $this->generateNextPrDocNo($date);
    }

    private function generateNextPrDocNo(Carbon $docDate): string
    {
        // Bravo PR: PRyy/mm-### (số tăng theo tháng), khác QR (QRmm/yy-###).
        $docNoPrefix = self::DOC_CODE
            .$docDate->format('y')
            .'/'
            .$docDate->format('m')
            .'-';
        $maxDocNo = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::DOC_CODE)
            ->where(function ($q): void {
                $q->where('PurHH', 1)->orWhere('PurTT', 1)->orWhere('PurNL', 1);
            })
            ->where('IsActive', 1)
            ->where('DocNo', 'like', $docNoPrefix.'%')
            ->max('DocNo');
        $nextSequence = 1;
        if (is_string($maxDocNo) && str_starts_with($maxDocNo, $docNoPrefix)) {
            $suffix = substr($maxDocNo, strlen($docNoPrefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $nextSequence = (int) $suffix + 1;
            }
        }

        return $docNoPrefix.($nextSequence >= 1000
            ? (string) $nextSequence
            : str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT));
    }

    /**
     * Dòng chi tiết BP — phân trang / filter / sort cho AG Grid.
     *
     * @return array{items: list<array<string, mixed>>, total: int}|null
     */
    public function listItems(
        string $bizDocKey,
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'asc',
        string $userLanguage = 'vi',
    ): ?array {
        $bizDocId = $this->resolveBizDocId($bizDocKey);
        if ($bizDocId === null) {
            return null;
        }

        $colSql = [
            'row_id' => 'CAST(d.RowId AS NVARCHAR(64))',
            'item_code' => 'B20Item.Code',
            'item_name' => 'B20Item.Name',
            'specifications' => 'd.Specifications',
            'unit' => 'd.Unit',
            'quantity9' => 'd.Quantity9',
            'estimated_quotation_date' => 'd.EstimatedQuotationDate',
            'estimated_time_delivery' => 'd.EstimatedTimeDelivery',
            'remark' => 'd.Remark',
            'current_quantity' => 'd.CurrentQuantity',
            'project_name' => 'B20Product.Name',
        ];
        $allowedSortKeys = array_keys($colSql);

        $query = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDocDetail AS d WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'd.ItemId', '=', 'B20Item.Id')
            ->leftJoin(DB::raw('B20Product WITH (NOLOCK)'), 'd.ProductId', '=', 'B20Product.Id')
            ->whereRaw('CAST(d.BizDocId AS NVARCHAR(64)) = ?', [$bizDocId])
            ->where('d.IsGroup', 0)
            ->where('d.IsActive', 1)
            ->selectRaw('
                CAST(d.RowId AS NVARCHAR(64))     AS row_id,
                B20Item.Code                      AS item_code,
                B20Item.Name                      AS item_name,
                d.Specifications                  AS specifications,
                d.Unit                            AS unit,
                d.Quantity9                       AS quantity9,
                d.EstimatedQuotationDate          AS estimated_quotation_date,
                d.EstimatedTimeDelivery           AS estimated_time_delivery,
                d.Remark                          AS remark,
                d.CurrentQuantity                 AS current_quantity,
                B20Product.Name                   AS project_name
            ');

        if ($search !== null && mb_strlen($search) >= self::MIN_SEARCH_LEN) {
            $kw = $search;
            $keys = array_slice(array_values(array_filter(
                ['item_code', 'item_name', 'specifications', 'unit', 'remark'],
                fn (string $k) => isset($colSql[$k])
            )), 0, self::MAX_SEARCH_COLS);

            $query->where(function ($q) use ($keys, $colSql, $kw): void {
                foreach ($keys as $key) {
                    $q->orWhereRaw('('.$colSql[$key].') LIKE ?', ['%'.$kw.'%']);
                }
            });
        }

        $this->applyAgGridFilters($query, $filters, $colSql);

        $countKey = 'request_inquiry_items:count:'.md5(serialize([$bizDocId, $search, $filters]));
        $total = (int) Cache::remember($countKey, self::COUNT_TTL, fn () => (clone $query)->count());

        $validOrder = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
            if ($sort !== null && preg_match('/^[A-Za-z0-9_]+$/', $sort) && in_array($sort, $allowedSortKeys, true)) {
                $query->orderByRaw($colSql[$sort].' '.$validOrder);
            } else {
            $query->orderByRaw('B20Item.Code ASC');
            }

            $offset = ($page - 1) * $perPage;
        $rows = $query->offset($offset)->limit($perPage)->get();
        $pageRowIds = $rows->pluck('row_id')->map(static fn ($id): string => trim((string) $id))->all();
        $statusByRowId = $this->detailStatusesByRowId($pageRowIds);
        // Status changes are synced by the 5s scan / supplier selection approval; only lines never synced yet pay for a Bravo sync here.
        if (count($statusByRowId) < count(array_filter(array_unique($pageRowIds)))) {
            $this->syncDetailsSafely($bizDocId);
            $statusByRowId = $this->detailStatusesByRowId($pageRowIds);
        }
        $selected = $this->selectedQuoteFields($pageRowIds);
        $statusNames = array_column(app(LookupService::class)->docStatuses($userLanguage), 'name', 'id');

        return [
            'items' => $rows->map(function ($r) use ($statusByRowId, $statusNames, $selected): array {
                $row = [...(array) $r, ...($selected[trim((string) ($r->row_id ?? ''))] ?? [])];
                $docStatus = $statusByRowId[trim((string) ($row['row_id'] ?? ''))] ?? null;
                $row['doc_status'] = $docStatus;
                // Quotation slug only drives the badge colour; the label is Bravo's own status name.
                $row['status'] = $docStatus === null ? null : QuotationStatus::slugForBravoDocStatus($docStatus);
                $row['status_label'] = $docStatus === null ? null : ($statusNames[$docStatus] ?? (string) $docStatus);

                return $row;
            })->all(),
            'total' => $total,
        ];
    }

    /**
     * NCC, giá, tiến độ, spec của báo giá đã duyệt chọn cho từng dòng PR — đọc trực tiếp từ báo giá, không ghi về phiếu PR.
     *
     * @param  list<string>  $rowIds
     * @return array<string, array{selected_supplier: string, selected_unit_price: ?float, selected_currency: string, selected_total_amount: ?float, selected_lead_time_days: mixed, selected_specification: ?string}>
     */
    private function selectedQuoteFields(array $rowIds): array
    {
        $selected = $this->repository->selectedQuotesByRowId($rowIds);
        if ($selected === []) {
            return [];
        }

        $docs = app(QuotationRepository::class)->mapBizDocFields(array_column($selected, 'biz_doc_id_qr'));
        $currencyContext = array_map(static fn (array $doc): array => [
            'exchange_rate' => $doc['currency_rate'],
            'is_foreign' => ! in_array(strtoupper((string) $doc['currency_code']), ['', 'VND'], true),
        ], $docs);
        $names = [];
        foreach (app(QuotationReviewRepository::class)->lookupSupplierNames(array_column($docs, 'company_code')) as $supplier) {
            $names[trim((string) $supplier->company_code)] = (string) $supplier->company_name;
        }

        $quotes = app(QuotationRequestService::class)->appendSupplierQuoteFieldsFromBravo(
            array_map(static fn (object $row): array => (array) $row, array_values($selected)),
            $currencyContext,
        );
        $mergedRowIds = [];
        foreach ($quotes as $quote) {
            $ids = json_decode((string) $quote['arr_row_id_pr'], true) ?? [];
            if (count($ids) > 1) {
                array_push($mergedRowIds, ...$ids);
            }
        }
        $quantities = $mergedRowIds === [] ? [] : $this->repository->quantitiesByRowId(array_values(array_unique($mergedRowIds)));

        $fields = [];
        foreach ($quotes as $quote) {
            $rowId = (string) $quote['row_id'];
            $doc = $docs[trim((string) $quote['biz_doc_id_qr'])] ?? null;
            $code = (string) ($doc['company_code'] ?? '');
            $total = $quote['total_amount'];
            $fields[$rowId] = [
                'selected_supplier' => ($names[$code] ?? '') !== '' ? $names[$code] : $code,
                'selected_unit_price' => $quote['unit_price_before_tax'],
                'selected_currency' => (string) ($doc['currency_code'] ?? ''),
                'selected_total_amount' => $total === null ? null : round($total * self::quantityShare($rowId, json_decode((string) $quote['arr_row_id_pr'], true) ?? [], $quantities), 2),
                'selected_lead_time_days' => $quote['lead_time_days'],
                'selected_specification' => $quote['specification'],
            ];
        }

        return $fields;
    }

    /**
     * Phần thành tiền thuộc về 1 dòng PR khi nhiều dòng gộp chung 1 dòng báo giá: chia theo số lượng.
     *
     * @param  list<string>  $mergedRowIds
     * @param  array<string, float>  $quantities
     */
    public static function quantityShare(string $rowId, array $mergedRowIds, array $quantities): float
    {
        if (count($mergedRowIds) < 2) {
            return 1.0;
        }
        $sum = array_sum(array_map(static fn ($id): float => $quantities[$id] ?? 0.0, $mergedRowIds));

        return $sum > 0 ? ($quantities[$rowId] ?? 0.0) / $sum : 1 / count($mergedRowIds);
    }

    /**
     * doc_status của dòng hàng từ request_inquiries_detail (procurement DB), keyed by Bravo RowId.
     *
     * @param  list<string>  $rowIds
     * @return array<string, int>
     */
    private function detailStatusesByRowId(array $rowIds): array
    {
        $rowIds = array_values(array_filter(array_unique($rowIds), static fn (string $id): bool => $id !== ''));
        if ($rowIds === []) {
            return [];
        }

        return DB::connection('procurement')->table('request_inquiries_detail')
            ->whereIn('row_id_pr', $rowIds)
            ->pluck('doc_status', 'row_id_pr')
            ->mapWithKeys(static fn ($status, $rowId): array => [trim((string) $rowId) => (int) $status])
            ->all();
    }

    /**
     * @param  array<string, string>  $colSql
     * @param  array<string, string>  $colAliases
     * @param  list<string>  $compoundFilterCols
     */
    public static function applyAgGridFilters(
        $query,
        array $filters,
        array $colSql,
        ?callable $compoundFilter = null,
        array $colAliases = [],
        array $compoundFilterCols = [],
    ): void {
        foreach ($filters as $col => $model) {
            if (
                ! is_string($col)
                || ! preg_match('/^[A-Za-z0-9_]+$/', $col)
                || ! is_array($model)
            ) {
                continue;
            }

            if (isset($colAliases[$col])) {
                $col = $colAliases[$col];
            }

            if (! isset($colSql[$col])) {
                continue;
            }

            $sqlCol = $colSql[$col];
            $isCompound = in_array($col, $compoundFilterCols, true) && $compoundFilter !== null;

            if (
                isset($model['operator'], $model['conditions'])
                && is_string($model['operator'])
                && is_array($model['conditions'])
                && $model['conditions'] !== []
            ) {
                $joinMethod = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $conditions = array_values(array_filter($model['conditions'], 'is_array'));
                $query->where(function ($q) use ($sqlCol, $conditions, $joinMethod, $compoundFilter, $isCompound): void {
                    foreach ($conditions as $index => $condition) {
                        $boolean = $index === 0 ? 'where' : $joinMethod;
                        if ($isCompound) {
                            $compoundFilter($q, $condition, $boolean);
                        } else {
                            self::applyOneFilter($q, $sqlCol, $condition, $boolean);
                        }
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
                $query->where(function ($q) use ($sqlCol, $c1, $c2, $joinMethod, $compoundFilter, $isCompound): void {
                    if ($c1) {
                        if ($isCompound) {
                            $compoundFilter($q, $c1, 'where');
                        } else {
                            self::applyOneFilter($q, $sqlCol, $c1, 'where');
                        }
                    }
                    if ($c2) {
                        if ($isCompound) {
                            $compoundFilter($q, $c2, $joinMethod);
                        } else {
                            self::applyOneFilter($q, $sqlCol, $c2, $joinMethod);
                        }
                    }
                });

                continue;
            }

            if ($isCompound) {
                $query->where(function ($q) use ($model, $compoundFilter): void {
                    $compoundFilter($q, $model, 'where');
                });
            } else {
                self::applyOneFilter($query, $sqlCol, $model, 'where');
            }
        }
    }

    private static function applyOneFilter($q, string $sqlCol, array $model, string $boolean): void
    {
        $type = strtolower((string) ($model['type'] ?? 'contains'));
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

        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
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
    }

    private function resolveBizDocId(string $key): ?string
    {
        $key = trim($key);
        if ($key === '') {
            return null;
        }

        $row = DB::connection(self::CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', 'PR')
            ->where(function ($q): void {
                $q->where('PurHH', 1)->orWhere('PurTT', 1)->orWhere('PurNL', 1);
            })
            ->where('IsActive', 1)
            ->where(function ($q) use ($key): void {
                $q->whereRaw('CAST(BizDocId AS NVARCHAR(64)) = ?', [$key])
                    ->orWhere('DocNo', '=', $key);
            })
            ->first(['BizDocId']);

        if ($row === null || $row->BizDocId === null) {
            return null;
        }

        return (string) $row->BizDocId;
    }

    /**
     * @return list<string>
     */
    public static function splitEmployeeIds(?string $raw): array
    {
        if ($raw === null) {
            return [];
        }

        $seen = [];
        $out = [];
        foreach (explode(',', $raw) as $part) {
            $id = trim($part);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $id;
        }

        return $out;
    }

    /**
     * @param  list<string>  $employeeIds
     * @param  array<string, array{username?: string|null, name?: string|null}>  $lookup
     */
    public static function formatEmployeeDisplayLabels(array $employeeIds, array $lookup): ?string
    {
        $parts = [];
        foreach ($employeeIds as $id) {
            $row = $lookup[$id] ?? [];
            $label = UserRepository::formatUserLookupLabel(
                mb_strtolower(trim((string) ($row['username'] ?? ''))),
                isset($row['name']) ? (string) $row['name'] : null,
            );
            if ($label !== '') {
                $parts[] = $label;
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    public static function normalizeFlag(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        $raw = strtolower(trim((string) $value));

        return $raw === '1' || $raw === 'true' ? 1 : 0;
    }

    /**
     * Incremental scan: SQL Server rowversion cursor + recovery is_sent_mail=false.
     */
    public function processPending(): int
    {
        $started = microtime(true);
        $stats = [
            'strategy' => 'rowversion',
            'batches' => 0,
            'source_rows_read' => 0,
            'pr_rows' => 0,
            'eligible' => 0,
            'skipped' => 0,
            'queued' => 0,
            'backlog' => false,
            'checkpoint_before' => null,
            'checkpoint_after' => null,
            'bootstrapped' => false,
        ];

        try {
            $last = $this->repository->getCheckpoint();
            $high = $this->repository->currentRowVersion();
            if ($last === null) {
                $this->repository->saveCheckpoint($high);
                $stats['bootstrapped'] = true;
                $stats['checkpoint_after'] = $high;
                Log::info('pr_document_scan_bootstrap', [
                    'strategy' => $stats['strategy'],
                    'row_version' => $high,
                ]);

                return 0;
            }

            $stats['checkpoint_before'] = $last;
            $budget = $this->maxQueuedPerRun();
            $cursor = $last;
            $batchSize = $this->scanBatchSize();
            $maxBatches = $this->scanMaxBatches();

            for ($i = 0; $i < $maxBatches && RequestInquiryRepository::compareRowVersion($cursor, $high) < 0 && $stats['queued'] < $budget; $i++) {
                $rows = $this->repository->listPrDocsAfterRowVersion($cursor, $high, $batchSize);
                $stats['batches']++;
                $stats['source_rows_read'] += count($rows);

                if ($rows === []) {
                    $this->repository->saveCheckpoint($high);
                    $cursor = $high;
                    break;
                }

                $stopRv = $this->processScanRows($rows, $stats, $budget);
                $lastRowRv = (string) ($rows[array_key_last($rows)]['row_version'] ?? '');
                if ($stopRv !== null) {
                    $this->repository->saveCheckpoint($stopRv);
                    $cursor = $stopRv;
                } else {
                    break;
                }

                if (RequestInquiryRepository::compareRowVersion($stopRv, $lastRowRv) < 0) {
                    break;
                }

                if (count($rows) < $batchSize) {
                    if (RequestInquiryRepository::compareRowVersion($cursor, $high) < 0 && $stats['queued'] < $budget) {
                        $this->repository->saveCheckpoint($high);
                        $cursor = $high;
                    }
                    break;
                }
            }

            $stats['backlog'] = RequestInquiryRepository::compareRowVersion($cursor, $high) < 0;

            if ($stats['queued'] < $budget) {
                $unsent = $this->repository->listUnsentBizDocIds($this->recoveryBatchSize());
                if ($unsent !== []) {
                    $recoveryRows = $this->repository->listDocsByBizDocIds($unsent);
                    $this->processScanRows($recoveryRows, $stats, $budget);
                }
            }

            $stats['checkpoint_after'] = $this->repository->getCheckpoint();
        } catch (Throwable $e) {
            $stats['error'] = $e->getMessage();
            Log::error('pr_document_scan_failed', $stats);
            throw $e;
        }

        $durationMs = (int) round((microtime(true) - $started) * 1000);
        $stats['duration_ms'] = $durationMs;
        $this->logScan($stats);

        return (int) $stats['queued'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $stats
     */
    private function processScanRows(array $rows, array &$stats, int $budget): ?string
    {
        $advanced = null;
        $employeeIds = [];
        foreach ($rows as $row) {
            if (strtoupper((string) ($row['doc_code'] ?? '')) !== RequestInquiryRepository::DOC_CODE) {
                continue;
            }
            foreach (self::splitEmployeeIds(isset($row['pur_employee_id']) ? (string) $row['pur_employee_id'] : null) as $id) {
                $employeeIds[] = $id;
            }
            if (($row['employee_id'] ?? null) !== null) {
                $employeeIds[] = (string) $row['employee_id'];
            }
        }
        $emailsById = $this->repository->emailsByEmployeeIds($employeeIds);

        foreach ($rows as $row) {
            $rv = (string) ($row['row_version'] ?? '');
            $docCode = strtoupper((string) ($row['doc_code'] ?? ''));
            if ($docCode !== RequestInquiryRepository::DOC_CODE) {
                $stats['skipped']++;
                $advanced = $rv !== '' ? $rv : $advanced;
                continue;
            }

            $stats['pr_rows']++;
            $this->syncDetailsSafely((string) ($row['biz_doc_id'] ?? ''));
            $hasTo = $this->hasResolvableTo($row, $emailsById);
            $fieldEligible = (int) ($row['doc_status'] ?? 0) === RequestInquiryRepository::DOC_STATUS_READY
                && trim((string) ($row['pur_employee_id'] ?? '')) !== '';

            if ($fieldEligible && $hasTo) {
                if ($stats['queued'] >= $budget) {
                    return $advanced;
                }
                if ($this->dispatchOne($row, $emailsById)) {
                    $stats['queued']++;
                }
                $stats['eligible']++;
                $advanced = $rv !== '' ? $rv : $advanced;
                continue;
            }

            $stats['skipped']++;
            $advanced = $rv !== '' ? $rv : $advanced;
        }

        return $advanced;
    }

    private function syncDetailsSafely(string $bizDocId): void
    {
        if ($bizDocId === '') {
            return;
        }
        try {
            $this->repository->syncDetails($bizDocId);
        } catch (Throwable $e) {
            // Never block PR create/mail on detail sync; the next scan or `request-inquiry:sync-details` retries.
            Log::warning('pr_document_detail_sync_failed', [
                self::LOG_CONTEXT_BIZ_DOC_ID => $bizDocId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, string>  $emailsById
     */
    private function hasResolvableTo(array $doc, array $emailsById): bool
    {
        foreach (self::splitEmployeeIds(isset($doc['pur_employee_id']) ? (string) $doc['pur_employee_id'] : null) as $id) {
            if (isset($emailsById[$id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function logScan(array $stats): void
    {
        $durationMs = (int) ($stats['duration_ms'] ?? 0);
        $slow = $durationMs >= $this->slowScanMs();
        $hasWork = ((int) ($stats['queued'] ?? 0)) > 0
            || ((int) ($stats['pr_rows'] ?? 0)) > 0
            || ((bool) ($stats['backlog'] ?? false))
            || $slow;

        if (! $hasWork) {
            return;
        }

        if ($slow) {
            Log::warning('pr_document_scan_slow', $stats);

            return;
        }

        Log::info('pr_document_scan', $stats);
    }

    public function autoCreateQuotationRequests(): int
    {
        $started = microtime(true);
        $stats = [
            'batches' => 0,
            'source_rows_read' => 0,
            'pr_rows' => 0,
            'eligible' => 0,
            'skipped' => 0,
            'created' => 0,
            'backlog' => false,
            'checkpoint_before' => null,
            'checkpoint_after' => null,
            'bootstrapped' => false,
        ];

        try {
            $last = $this->repository->getQrCheckpoint();
            $high = $this->repository->currentRowVersion();
            if ($last === null) {
                $this->repository->saveQrCheckpoint($high);
                $stats['bootstrapped'] = true;
                $stats['checkpoint_after'] = $high;
                Log::info('pr_document_auto_qr_bootstrap', ['row_version' => $high]);

                return 0;
            }

            $stats['checkpoint_before'] = $last;
            $budget = $this->qrMaxCreatedPerRun();
            $cursor = $last;
            $batchSize = $this->qrScanBatchSize();
            $maxBatches = $this->qrScanMaxBatches();

            for ($i = 0; $i < $maxBatches && RequestInquiryRepository::compareRowVersion($cursor, $high) < 0 && $stats['created'] < $budget; $i++) {
                $rows = $this->repository->listPrDocsAfterRowVersion($cursor, $high, $batchSize);
                $stats['batches']++;
                $stats['source_rows_read'] += count($rows);

                if ($rows === []) {
                    $this->repository->saveQrCheckpoint($high);
                    $cursor = $high;
                    break;
                }

                $stopRv = $this->scanRowsForAutoQuotationRequests($rows, $stats, $budget);
                $lastRowRv = (string) ($rows[array_key_last($rows)]['row_version'] ?? '');
                if ($stopRv !== null) {
                    $this->repository->saveQrCheckpoint($stopRv);
                    $cursor = $stopRv;
                } else {
                    break;
                }

                if (RequestInquiryRepository::compareRowVersion($stopRv, $lastRowRv) < 0) {
                    break;
                }

                if (count($rows) < $batchSize) {
                    if (RequestInquiryRepository::compareRowVersion($cursor, $high) < 0 && $stats['created'] < $budget) {
                        $this->repository->saveQrCheckpoint($high);
                        $cursor = $high;
                    }
                    break;
                }
            }

            $stats['backlog'] = RequestInquiryRepository::compareRowVersion($cursor, $high) < 0;
            $stats['checkpoint_after'] = $this->repository->getQrCheckpoint();
        } catch (Throwable $e) {
            $stats['error'] = $e->getMessage();
            Log::error('pr_document_auto_qr_scan_failed', $stats);
            throw $e;
        }

        $stats['duration_ms'] = (int) round((microtime(true) - $started) * 1000);
        $this->logAutoQrScan($stats);

        return (int) $stats['created'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $stats
     */
    private function scanRowsForAutoQuotationRequests(array $rows, array &$stats, int $budget): ?string
    {
        $advanced = null;

        foreach ($rows as $row) {
            $rv = (string) ($row['row_version'] ?? '');
            $docCode = strtoupper((string) ($row['doc_code'] ?? ''));
            if ($docCode !== RequestInquiryRepository::DOC_CODE) {
                $stats['skipped']++;
                $advanced = $rv !== '' ? $rv : $advanced;
                continue;
            }

            $stats['pr_rows']++;

            $purEmployeeIds = self::splitEmployeeIds(isset($row['pur_employee_id']) ? (string) $row['pur_employee_id'] : null);
            $fieldEligible = in_array((int) ($row['doc_status'] ?? 0), RequestInquiryRepository::DOC_STATUSES_QUOTABLE, true)
                && $purEmployeeIds !== [];

            if (! $fieldEligible) {
                $stats['skipped']++;
                $advanced = $rv !== '' ? $rv : $advanced;
                continue;
            }

            if ($stats['created'] >= $budget) {
                return $advanced;
            }

            $created = $this->createQuotationRequestsForPrDoc($row, $purEmployeeIds);
            if ($created > 0) {
                $stats['eligible']++;
                $stats['created'] += $created;
            } else {
                $stats['skipped']++;
            }
            $advanced = $rv !== '' ? $rv : $advanced;
        }

        return $advanced;
    }

    /**
     * Tạo 1 yêu cầu báo giá / người phụ trách mua hàng (đã map được user nội bộ) cho 1 PR doc.
     * PIC không map được account local thì bỏ qua người đó; vẫn tạo cho các PIC còn lại.
     * Bỏ qua TOÀN BỘ PR doc (trả 0) nếu: không xác định được người lập (EmployeeId) / người lập
     * không map được user nội bộ, không còn PIC nào map được, hoặc không còn sản phẩm groupable.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $purEmployeeIds
     */
    private function createQuotationRequestsForPrDoc(array $row, array $purEmployeeIds): int
    {
        $bizDocId = trim((string) ($row['biz_doc_id'] ?? ''));
        if ($bizDocId === '') {
            return 0;
        }

        $creatorEmployeeIds = self::splitEmployeeIds(isset($row['employee_id']) ? (string) $row['employee_id'] : null);
        $creatorEmployeeId = $creatorEmployeeIds[0] ?? null;
        if ($creatorEmployeeId === null) {
            return 0;
        }

        // users live in Auth; resolve Bravo EmployeeId -> app user id there.
        $userRepository = app(UserRepository::class);
        $creatorUserId = $userRepository->findAppUserIdByBravoEmployeeId((int) $creatorEmployeeId);
        if ($creatorUserId === null) {
            return 0;
        }

        $assigneeUserIds = [];
        foreach ($purEmployeeIds as $employeeId) {
            $userId = $userRepository->findAppUserIdByBravoEmployeeId((int) $employeeId);
            if ($userId === null) {
                continue;
            }
            $assigneeUserIds[] = $userId;
        }
        $assigneeUserIds = array_values(array_unique($assigneeUserIds));
        if ($assigneeUserIds === []) {
            return 0;
        }

        $quotationRequestService = app(QuotationRequestService::class);
        $items = $quotationRequestService->fetchGroupableItemsForBizDoc($bizDocId);
        if ($items === []) {
            return 0;
        }

        $payloads = array_map(static fn (int $assigneeUserId): array => [
            'person_in_charge_user_id' => $assigneeUserId,
            'created_by_user_id' => $creatorUserId,
            'items' => $items,
        ], $assigneeUserIds);

        $type = PrDocumentType::tryFromRow($row) ?? PrDocumentType::Inquiry;

        return count($quotationRequestService->createManyForAutoPrDocument($payloads, $creatorUserId, $type));
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function logAutoQrScan(array $stats): void
    {
        $durationMs = (int) ($stats['duration_ms'] ?? 0);
        $slow = $durationMs >= $this->slowScanMs();
        $hasWork = ((int) ($stats['created'] ?? 0)) > 0
            || ((int) ($stats['pr_rows'] ?? 0)) > 0
            || ((bool) ($stats['backlog'] ?? false))
            || $slow;

        if (! $hasWork) {
            return;
        }

        if ($slow) {
            Log::warning('pr_document_auto_qr_scan_slow', $stats);

            return;
        }

        Log::info('pr_document_auto_qr_scan', $stats);
    }

    private function qrScanBatchSize(): int
    {
        return max(1, (int) config('services.pr_document.qr_scan_batch_size', 500));
    }

    private function qrScanMaxBatches(): int
    {
        return max(1, (int) config('services.pr_document.qr_scan_max_batches', 5));
    }

    private function qrMaxCreatedPerRun(): int
    {
        return max(1, (int) config('services.pr_document.qr_max_created_per_run', 100));
    }

    private function scanBatchSize(): int
    {
        return max(1, (int) config('services.pr_document.scan_batch_size', 500));
    }

    private function scanMaxBatches(): int
    {
        return max(1, (int) config('services.pr_document.scan_max_batches', 5));
    }

    private function recoveryBatchSize(): int
    {
        return max(1, (int) config('services.pr_document.recovery_batch_size', 200));
    }

    private function maxQueuedPerRun(): int
    {
        return max(1, (int) config('services.pr_document.max_queued_per_run', 200));
    }

    private function slowScanMs(): int
    {
        return max(1, (int) config('services.pr_document.slow_scan_ms', 2000));
    }

    /**
     * @param  array{biz_doc_id: string, doc_no: string, pur_employee_id: string, employee_id: string|null}  $doc
     * @param  array<string, string>  $emailsById
     */
    private function dispatchOne(array $doc, array $emailsById): bool
    {
        $bizDocId = $doc['biz_doc_id'];
        $toRaw = [];
        foreach (self::splitEmployeeIds($doc['pur_employee_id']) as $id) {
            if (isset($emailsById[$id])) {
                $toRaw[] = $emailsById[$id];
            }
        }

        $ccRaw = [];
        $ccEmployeeId = $doc['employee_id'] ?? null;
        if ($ccEmployeeId !== null && isset($emailsById[$ccEmployeeId])) {
            $ccRaw[] = $emailsById[$ccEmployeeId];
        }

        $recipients = MailRecipients::normalize($toRaw, $ccRaw);
        if ($recipients['to'] === []) {
            return false;
        }

        $row = $this->repository->firstOrCreate($bizDocId);
        if ($row['is_sent_mail'] === true) {
            return false;
        }

        $type = PrDocumentType::tryFromRow($doc) ?? PrDocumentType::Inquiry;
        $path = (string) (config('app.frontend_paths.'.$type->frontendPathConfigKey()) ?? $type->defaultFrontendPath());
        $listUrl = rtrim((string) config('app.procurement_url', config('app.url')), '/').$path;
        $docNo = $doc['doc_no'] !== '' ? $doc['doc_no'] : $bizDocId;

        try {
            $this->mailService->queue(
                $recipients['to'],
                new PrDocumentReadyNotification($docNo, 'vi', $listUrl, $type),
                'pr_document_mail_failed',
                [
                    self::LOG_CONTEXT_BIZ_DOC_ID => $bizDocId,
                    self::LOG_CONTEXT_UNIQUE_ID => 'pr_document:'.$bizDocId,
                ],
                $recipients['cc'],
            );
        } catch (Throwable) {
            return false;
        }

        $this->repository->markSent($bizDocId);
        $this->syncDetailsSafely($bizDocId);

        return true;
    }
}
