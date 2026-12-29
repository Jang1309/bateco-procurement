<?php

namespace App\Repositories\QuoteManagement;

use App\Models\QuotationStatus;
use App\Services\QuoteManagement\QuotationRequestService;
use Illuminate\Support\Facades\DB;

class QuotationDocRepository
{
    private const BRAVO_CONNECTION = 'bravo';

    private const BRAVO_QR_DOC_CODE = 'QR';

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listAll(
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        ?string $search,
        array $filters,
        string $userLanguage = 'vi',
    ): array {
        $lang = strtolower(trim($userLanguage)) === 'en' ? 'en' : 'vi';
        $statusCol = $lang === 'en'
            ? 'B00DocStatus.DocStatusName_English'
            : 'B00DocStatus.DocStatusName';

        $colSql = [
            'code' => 'doc.DocNo',
            'quotation_code' => 'doc.DocNo',
            'quote_date' => 'doc.DocDate',
            'company_code' => 'cust.Code',
            'supplier_name' => 'cust.Name',
            'status' => $statusCol,
            'address' => 'doc.Address',
            'employee_name' => 'emp.Name',
        ];

        $query = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc AS doc WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Customer AS cust WITH (NOLOCK)'), 'doc.CustomerId', '=', 'cust.Id')
            ->leftJoin(DB::raw('B00DocStatus WITH (NOLOCK)'), 'doc.DocStatus', '=', 'B00DocStatus.DocStatusKey')
            ->leftJoin(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'doc.EmployeeId', '=', 'emp.Id')
            ->where('doc.DocCode', self::BRAVO_QR_DOC_CODE)
            ->where('doc.IsActive', 1)
            ->where('doc.IsGroup', 0)
            ->selectRaw("
                doc.Id AS id,
                CAST(doc.BizDocId AS NVARCHAR(64)) AS biz_doc_id_qr,
                doc.DocNo AS code,
                doc.DocNo AS quotation_code,
                doc.DocDate AS quote_date,
                doc.DocStatus AS doc_status,
                {$statusCol} AS status,
                doc.CurrencyCode AS currency_code,
                doc.ExchangeRate AS currency_rate,
                doc.Description AS description,
                doc.PaymentTermsCode AS payment_terms_code,
                doc.ShipViaCode AS ship_via_code,
                doc.FreightTermsCode AS freight_terms_code,
                doc.FobPointCode AS fob_point_code,
                doc.PortOfLoading AS port_of_loading,
                doc.Address AS address,
                CAST(doc.EmployeeId AS NVARCHAR(64)) AS employee_id,
                doc.TotalAmount0 AS total_amount0,
                doc.TotalAmount3 AS total_amount3,
                doc.TotalAmount AS total_amount,
                doc.TotalOriginalAmount0 AS total_original_amount0,
                doc.TotalOriginalAmount3 AS total_original_amount3,
                doc.TotalOriginalAmount AS total_original_amount,
                doc.CreatedAt AS created_at,
                doc.ModifiedAt AS updated_at,
                RTRIM(cust.Code) AS company_code,
                RTRIM(cust.Name) AS supplier_name
            ");

        if ($search !== null && mb_strlen(trim($search)) >= 1) {
            $kw = trim($search);
            $query->where(function ($q) use ($kw, $statusCol): void {
                $q->where('doc.DocNo', 'like', '%'.$kw.'%')
                    ->orWhere('cust.Code', 'like', '%'.$kw.'%')
                    ->orWhere('cust.Name', 'like', '%'.$kw.'%')
                    ->orWhereRaw('('.$statusCol.') LIKE ?', ['%'.$kw.'%'])
                    ->orWhere('emp.Name', 'like', '%'.$kw.'%')
                    ->orWhereRaw('EXISTS (SELECT 1 FROM B00UserList AS ul WITH (NOLOCK) WHERE ul.EmployeeId = emp.Id AND ul.IsGroup = 0 AND ul.UserName LIKE ?)', ['%'.$kw.'%']);
            });
        }

        foreach ($filters as $col => $model) {
            if (! is_string($col) || ! is_array($model)) {
                continue;
            }
            $value = trim((string) ($model['filter'] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($col === 'status') {
                $query->whereRaw('('.$statusCol.') LIKE ?', ['%'.$value.'%']);

                continue;
            }
            if ($col === 'employee_name') {
                $query->where(function ($q) use ($value): void {
                    $q->whereRaw('emp.Name LIKE ?', ['%'.$value.'%'])
                        ->orWhereRaw('EXISTS (SELECT 1 FROM B00UserList AS ul WITH (NOLOCK) WHERE ul.EmployeeId = emp.Id AND ul.IsGroup = 0 AND ul.UserName LIKE ?)', ['%'.$value.'%']);
                });

                continue;
            }
            if (! isset($colSql[$col])) {
                continue;
            }
            $query->whereRaw($colSql[$col].' LIKE ?', ['%'.$value.'%']);
        }

        $total = (int) (clone $query)->count();

        $validOrder = $order === 'asc' ? 'asc' : 'desc';
        if ($sort !== null && isset($colSql[$sort])) {
            $query->orderBy($colSql[$sort], $validOrder);
        } else {
            // Nhóm theo quy trình để grid gom nhóm trạng thái đúng thứ tự.
            $query->orderByRaw(QuotationStatus::bravoDocStatusOrderSql('doc.DocStatus'))->orderByDesc('doc.DocDate');
        }

        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $items = $rows->map(static function ($row): array {
            $status = trim((string) ($row->status ?? ''));

            return [
                'id' => (int) $row->id,
                'biz_doc_id_qr' => trim((string) ($row->biz_doc_id_qr ?? '')),
                'code' => trim((string) ($row->code ?? '')),
                'quotation_code' => trim((string) ($row->quotation_code ?? '')),
                'doc_status' => isset($row->doc_status) ? (int) $row->doc_status : null,
                'status' => $status !== '' ? $status : null,
                'quote_date' => $row->quote_date !== null ? (string) $row->quote_date : null,
                'currency_code' => $row->currency_code !== null ? trim((string) $row->currency_code) : null,
                'currency_rate' => $row->currency_rate !== null ? (float) $row->currency_rate : null,
                'description' => trim((string) ($row->description ?? '')),
                'payment_terms_code' => trim((string) ($row->payment_terms_code ?? '')),
                'ship_via_code' => trim((string) ($row->ship_via_code ?? '')),
                'freight_terms_code' => trim((string) ($row->freight_terms_code ?? '')),
                'fob_point_code' => trim((string) ($row->fob_point_code ?? '')),
                'port_of_loading' => trim((string) ($row->port_of_loading ?? '')),
                'address' => trim((string) ($row->address ?? '')) ?: null,
                'employee_id' => trim((string) ($row->employee_id ?? '')) ?: null,
                'total_amount0' => $row->total_amount0 !== null ? (float) $row->total_amount0 : null,
                'total_amount3' => $row->total_amount3 !== null ? (float) $row->total_amount3 : null,
                'total_amount' => $row->total_amount !== null ? (float) $row->total_amount : null,
                'total_original_amount0' => $row->total_original_amount0 !== null ? (float) $row->total_original_amount0 : null,
                'total_original_amount3' => $row->total_original_amount3 !== null ? (float) $row->total_original_amount3 : null,
                'total_original_amount' => $row->total_original_amount !== null ? (float) $row->total_original_amount : null,
                'created_at' => $row->created_at !== null ? (string) $row->created_at : null,
                'updated_at' => $row->updated_at !== null ? (string) $row->updated_at : null,
                'company_code' => trim((string) ($row->company_code ?? '')),
                'supplier_name' => trim((string) ($row->supplier_name ?? '')) ?: null,
            ];
        })->all();

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listItemsByBizDocId(
        string $bizDocIdQr,
        int $page,
        int $perPage,
        ?string $sort,
        string $order,
        array $filters,
    ): array {
        $bizDocIdQr = trim($bizDocIdQr);
        if ($bizDocIdQr === '') {
            return ['items' => [], 'total' => 0];
        }

        $doc = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('DocCode', self::BRAVO_QR_DOC_CODE)
            ->whereRaw('CAST(BizDocId AS NVARCHAR(64)) = ?', [$bizDocIdQr])
            ->selectRaw('CurrencyCode, ExchangeRate')
            ->first();

        if ($doc === null) {
            return ['items' => [], 'total' => 0];
        }

        $currencyCode = strtoupper(trim((string) ($doc->CurrencyCode ?? 'VND')));
        $isForeign = $currencyCode !== '' && $currencyCode !== 'VND';
        $exchangeRate = $isForeign ? (float) ($doc->ExchangeRate ?? 0) : null;

        $lang = strtolower(trim((string) app()->getLocale())) === 'en' ? 'en' : 'vi';
        $taxNameCol = $lang === 'en' ? 'tax.Name2' : 'tax.Name';

        $colSql = [
            'request_project_code' => 'pr_doc.DocNo',
            'request_item_code' => 'it.code',
            'item_name' => 'it.Name',
        ];

        $query = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail AS d WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc AS doc WITH (NOLOCK)'), 'd.BizDocId', '=', 'doc.BizDocId')
            ->leftJoin(DB::raw('B20Item AS it WITH (NOLOCK)'), 'd.ItemId', '=', 'it.Id')
            ->leftJoin(DB::raw('B20ItemGroup AS ig WITH (NOLOCK)'), 'it.itemGroupCode', '=', 'ig.code')
            ->leftJoin(DB::raw('B20Tax AS tax WITH (NOLOCK)'), 'd.TaxCode', '=', 'tax.Code')
            ->leftJoin(DB::raw('B30BizDoc AS pr_doc WITH (NOLOCK)'), function ($join): void {
                $join->on('d.BizDocId_PR', '=', 'pr_doc.BizDocId')
                    ->where('pr_doc.DocCode', '=', 'PR')
                    ->where('pr_doc.PurHH', '=', 1)
                    ->where('pr_doc.IsActive', '=', 1);
            })
            ->where('d.IsGroup', 0)
            ->where('d.IsActive', 1)
            ->where('doc.DocCode', self::BRAVO_QR_DOC_CODE)
            ->whereRaw('CAST(doc.BizDocId AS NVARCHAR(64)) = ?', [$bizDocIdQr])
            ->selectRaw("
                d.Id AS id,
                CONVERT(VARCHAR(64), d.RowId) AS row_id,
                it.code AS item_code,
                it.Name AS item_name,
                ig.code AS item_group_code,
                ig.Name AS item_group_name,
                d.Unit AS unit,
                d.Specifications AS specification,
                d.Remark AS remark,
                d.EstimatedQuotationDate AS request_pakd_estimated_quotation_date,
                d.EstimatedTimeDelivery AS request_pakd_estimated_time_delivery,
                d.Quantity9 AS quantity9,
                d.OriginalUnitCost AS unit_price_before_tax,
                d.OriginalAmount9 AS original_amount9,
                d.OriginalAmount3 AS original_amount3,
                d.Amount9 AS amount9,
                d.Amount3 AS amount3,
                d.TaxCode AS tax_code,
                tax.Rate AS tax_rate,
                {$taxNameCol} AS tax_name,
                pr_doc.DocNo AS request_project_code
            ");

        foreach ($filters as $col => $model) {
            if (! is_string($col) || ! is_array($model) || ! isset($colSql[$col])) {
                continue;
            }
            $value = trim((string) ($model['filter'] ?? ''));
            if ($value === '') {
                continue;
            }
            $query->whereRaw($colSql[$col].' LIKE ?', ['%'.$value.'%']);
        }

        $total = (int) (clone $query)->count();

        $validOrder = $order === 'asc' ? 'asc' : 'desc';
        if ($sort !== null && isset($colSql[$sort])) {
            $query->orderBy($colSql[$sort], $validOrder);
        } else {
            $query->orderBy('d.Id', 'asc');
        }

        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        // Fields the supplier fills in that only PMSX stores.
        $localByRowId = DB::connection('procurement')->table('quotation_items as qi')
            ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
            ->where('q.biz_doc_id_qr', $bizDocIdQr)
            ->get(['qi.row_id_qr', 'qi.invoice_item_name', 'qi.quote_valid_until', 'qi.supplier_unit'])
            ->keyBy(static fn (object $item): string => QuotationRepository::normalizeRowIdQr($item->row_id_qr));

        $items = $rows->map(static function ($row) use ($isForeign, $exchangeRate, $localByRowId): array {
            $local = $localByRowId->get(QuotationRepository::normalizeRowIdQr($row->row_id));
            $moq = $row->quantity9 !== null ? (float) $row->quantity9 : 0.0;
            $originalAmount9 = $row->original_amount9 !== null ? (float) $row->original_amount9 : 0.0;
            $originalAmount3 = $row->original_amount3 !== null ? (float) $row->original_amount3 : 0.0;
            $amount9Vnd = $row->amount9 !== null ? (float) $row->amount9 : 0.0;
            $amount3Vnd = $row->amount3 !== null ? (float) $row->amount3 : 0.0;
            $unitCost = $row->unit_price_before_tax !== null ? (float) $row->unit_price_before_tax : null;
            $taxRate = $row->tax_rate !== null ? (float) $row->tax_rate : null;

            $before = $moq > 0 && $originalAmount9 > 0
                ? round($originalAmount9 / $moq, 4)
                : ($unitCost !== null && $unitCost > 0 ? $unitCost : null);
            $vat = $taxRate ?? 0.0;
            $after = $before !== null && $before > 0
                ? round($before * (1 + $vat / 100), 4)
                : null;

            $lineSubtotalForeign = $originalAmount9 > 0 ? round($originalAmount9, 2) : null;
            $lineSubtotalVnd = $amount9Vnd > 0 ? round($amount9Vnd, 2) : null;
            if ($lineSubtotalVnd === null && $lineSubtotalForeign !== null) {
                if ($isForeign && $exchangeRate !== null && $exchangeRate > 0) {
                    $lineSubtotalVnd = round($lineSubtotalForeign * $exchangeRate, 2);
                } elseif (! $isForeign) {
                    $lineSubtotalVnd = $lineSubtotalForeign;
                }
            }

            $taxAmountForeign = $originalAmount3 > 0 ? round($originalAmount3, 2) : null;
            $taxAmountVnd = $amount3Vnd > 0 ? round($amount3Vnd, 2) : null;
            if ($taxAmountVnd === null && $taxAmountForeign !== null) {
                if ($isForeign && $exchangeRate !== null && $exchangeRate > 0) {
                    $taxAmountVnd = round($taxAmountForeign * $exchangeRate, 2);
                } elseif (! $isForeign) {
                    $taxAmountVnd = $taxAmountForeign;
                }
            }

            $estimatedDate = $row->request_pakd_estimated_quotation_date;
            if ($estimatedDate instanceof \DateTimeInterface) {
                $estimatedDate = $estimatedDate->format('Y-m-d');
            } elseif ($estimatedDate !== null) {
                $estimatedDate = trim((string) $estimatedDate) ?: null;
            }

            $estimatedDelivery = $row->request_pakd_estimated_time_delivery;
            if ($estimatedDelivery instanceof \DateTimeInterface) {
                $estimatedDelivery = $estimatedDelivery->format('Y-m-d');
            } elseif ($estimatedDelivery !== null) {
                $estimatedDelivery = trim((string) $estimatedDelivery) ?: null;
            }

            return [
                'id' => (int) $row->id,
                'request_project_code' => trim((string) ($row->request_project_code ?? '')),
                'request_item_code' => trim((string) ($row->item_code ?? '')),
                'item_name' => trim((string) ($row->item_name ?? '')),
                'request_item_group_code' => trim((string) ($row->item_group_code ?? '')),
                'item_group_name' => trim((string) ($row->item_group_name ?? '')),
                ...QuotationRequestService::unitFields($row->unit, $local?->supplier_unit),
                'invoice_item_name' => $local?->invoice_item_name,
                'quote_valid_until' => $local?->quote_valid_until,
                'specification' => $row->specification !== null ? trim((string) $row->specification) : null,
                'remark' => $row->remark !== null ? trim((string) $row->remark) : null,
                'request_pakd_estimated_quotation_date' => $estimatedDate,
                'request_pakd_estimated_time_delivery' => $estimatedDelivery,
                'moq' => $moq > 0 ? $moq : null,
                'unit_price_before_tax' => $before,
                'tax_code' => $row->tax_code !== null ? trim((string) $row->tax_code) : null,
                'tax_name' => $row->tax_name !== null ? trim((string) $row->tax_name) : null,
                'vat_rate' => $taxRate,
                'unit_price_after_tax' => $after,
                'tax_amount' => $taxAmountForeign,
                'tax_amount_vnd' => $taxAmountVnd,
                'total_amount' => $lineSubtotalVnd,
                'total_amount_foreign' => $isForeign ? $lineSubtotalForeign : null,
            ];
        })->all();

        return ['items' => $items, 'total' => $total];
    }
}
