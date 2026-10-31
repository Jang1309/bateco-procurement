<?php

namespace App\Services\Imports;

use App\Models\ImportBatch;
use App\Models\ImportBatchRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class GoodsPurchaseValueStatementService
{
    private const FORMAT_UNKNOWN = 'unknown';

    private const FORMAT_LEGACY = 'legacy_purchase_report';

    private const FORMAT_STANDARD = 'standard_purchase_export';

    private const LEGACY_FIRST_DATA_ROW = 7;

    private const STANDARD_FIRST_DATA_ROW = 2;

    private const STANDARD_SCORE_MARKERS = [
        'docdate', 'docno', 'itemcode', 'itemname', 'quantity', 'unitcost',
        'amount', 'customercode', 'customername', 'rowid', 'id',
    ];

    private const LEGACY_HEADER_GROUPS = [
        ['chungtu', 'machungtu', 'loaichungtu'],
        ['ma', 'machungtu'],
        ['ngay', 'ngaychungtu'],
        ['so', 'sochungtu'],
        ['mahang', 'masanpham'],
        ['tenhang', 'tensanpham'],
        ['dvt', 'donvitinh'],
        ['madoituong', 'mancc', 'makhachhang'],
        ['tendoituong', 'tenncc', 'tenkhachhang'],
        ['soluong'],
        ['nguyengia', 'dongia'],
        ['thanhtien'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const STANDARD_CANONICAL_ALIASES = [
        'Id' => ['id'],
        'RowId' => ['rowid'],
        'DocDate' => ['docdate'],
        'DocNo' => ['docno'],
        'DocCode' => ['doccode'],
        'DocGroup' => ['docgroup'],
        'Ma_NVu' => ['manvu'],
        'Description' => ['description'],
        'InvoiceNo' => ['invoiceno'],
        'AtchDocNo' => ['atchdocno'],
        'DocSerialNo' => ['docserialno'],
        'CurrencyCode' => ['currencycode'],
        'ExchangeRate' => ['exchangerate'],
        'CustomerId' => ['customerid'],
        'CustomerCode' => ['customercode'],
        'CustomerName' => ['customername'],
        'Person' => ['person'],
        'TransCode' => ['transcode'],
        'ExpenseCatgId' => ['expensecatgid'],
        'DeptId' => ['deptid'],
        'EmployeeId' => ['employeeid'],
        'ItemId' => ['itemid'],
        'ItemCode' => ['itemcode'],
        'ItemName' => ['itemname'],
        'Unit' => ['unit'],
        'WarehouseId' => ['warehouseid'],
        'TaxCode' => ['taxcode'],
        'ProductId' => ['productid'],
        'ProductCode' => ['productcode'],
        'ProductName' => ['productname'],
        'ProductFileNo' => ['productfileno'],
        'BizDocId_PO' => ['bizdocidpo', 'bizdocid'],
        'Quantity' => ['quantity'],
        'UnitCost' => ['unitcost'],
        'OriginalUnitCost' => ['originalunitcost'],
        'UnitPrice' => ['unitprice'],
        'OriginalUnitPrice' => ['originalunitprice'],
        'Amount' => ['amount'],
        'Amount2' => ['amount2'],
        'Amount3' => ['amount3'],
        'Amount4' => ['amount4'],
        'Amount5' => ['amount5'],
        'ExpenseAmount' => ['expenseamount'],
        'OriginalAmount' => ['originalamount'],
        'OriginalAmount2' => ['originalamount2'],
        'OriginalAmount3' => ['originalamount3'],
        'OriginalExpenseAmount' => ['originalexpenseamount'],
        'TransCost' => ['transcost'],
        'TransAmount' => ['transamount'],
        'TotalCost' => ['totalcost'],
        'TotalAmount' => ['totalamount'],
        'Stt' => ['stt'],
        'DeliveredGiftQuantity' => ['deliveredgiftquantity'],
        'GiftItemId' => ['giftitemid'],
    ];

    public function handle(ImportBatch $batch): void
    {
        if (method_exists($batch, 'syncOriginal')) {
            $batch->syncOriginal();
        }

        $batch->update([
            'status' => 'processing',
            'started_at' => now(),
        ]);

        try {
            $fullPath = Storage::disk($batch->disk)->path($batch->file_path);

            if (! file_exists($fullPath)) {
                $batch->update([
                    'status' => 'failed',
                    'error_message' => __('api.purchase_goods_price.import_file_not_found'),
                    'finished_at' => now(),
                ]);

                return;
            }

            $worksheetInfos = IOFactory::createReaderForFile($fullPath)
                ->listWorksheetInfo($fullPath);

            $worksheetInfos = $this->prioritizeWorksheetInfos($worksheetInfos);

            $targetSheetInfo = $this->findTargetWorksheetInfo($worksheetInfos);
            if ($targetSheetInfo !== null) {
                $targetSheetName = (string) ($targetSheetInfo['worksheetName'] ?? '');
                $targetFormat = $this->detectFormat($fullPath, $targetSheetName);

                logger()->info('purchase_goods_price.import.target_sheet', [
                    'import_batch_id' => $batch->id,
                    'sheet_name' => $targetSheetName,
                    'detected_format' => $targetFormat,
                    'highest_row' => (int) ($targetSheetInfo['totalRows'] ?? 0),
                ]);

                if ($targetFormat !== self::FORMAT_UNKNOWN) {
                    $worksheetInfos = [$targetSheetInfo];
                }
            }

            $importableSheets = [];
            $sheetIndex = 0;

            foreach ($worksheetInfos as $worksheetInfo) {
                $sheetName = (string) ($worksheetInfo['worksheetName'] ?? '');
                $highestRow = (int) ($worksheetInfo['totalRows'] ?? 0);

                $format = $this->detectFormat($fullPath, $sheetName);

                if ($format === self::FORMAT_UNKNOWN) {
                    logger()->info('purchase_goods_price.import.detect_sheet', [
                        'import_batch_id' => $batch->id,
                        'sheet_name' => $sheetName,
                        'detected_format' => $format,
                        'highest_row' => $highestRow,
                    ]);

                    $sheetIndex++;

                    continue;
                }

                $headerMap = $format === self::FORMAT_STANDARD
                    ? $this->buildHeaderMapFromFile($fullPath, $sheetName)
                    : [];

                logger()->info('purchase_goods_price.import.detect_sheet', [
                    'import_batch_id' => $batch->id,
                    'sheet_name' => $sheetName,
                    'detected_format' => $format,
                    'highest_row' => $highestRow,
                    'header_map_keys' => $format === self::FORMAT_STANDARD ? array_keys($headerMap) : [],
                ]);

                $importableSheets[] = [
                    'sheet_index' => $sheetIndex,
                    'sheet_name' => $sheetName,
                    'format' => $format,
                    'highest_row' => $highestRow,
                    'header_map' => $headerMap,
                ];

                $sheetIndex++;
            }

            if ($importableSheets === []) {
                $batch->update([
                    'status' => 'failed',
                    'error_message' => 'Không tìm thấy sheet dữ liệu hợp lệ để import. Vui lòng kiểm tra file Excel.',
                    'finished_at' => now(),
                ]);

                return;
            }

            $batch->update([
                'detected_format' => (string) ($importableSheets[0]['format'] ?? null),
            ]);

            $totalRows = 0;
            foreach ($importableSheets as $sheet) {
                $totalRows += (int) $sheet['highest_row'];
            }
            $batch->update(['total_rows' => $totalRows]);

            $chunkSize = max((int) $batch->chunk_size, 100);

            foreach ($importableSheets as $sheet) {
                $highestRow = (int) $sheet['highest_row'];

                for ($startRow = 1; $startRow <= $highestRow; $startRow += $chunkSize) {
                    $endRow = min($startRow + $chunkSize - 1, $highestRow);

                    $this->processChunk(
                        batch: $batch,
                        fullPath: $fullPath,
                        sheetIndex: (int) $sheet['sheet_index'],
                        sheetName: (string) $sheet['sheet_name'],
                        startRow: $startRow,
                        endRow: $endRow,
                        format: (string) $sheet['format'],
                        headerMap: (array) $sheet['header_map'],
                    );

                    gc_collect_cycles();
                }
            }

            $batch->refresh();

            $finalStatus = ((int) $batch->failed_rows > 0)
                ? 'completed_with_errors'
                : 'completed';

            $batch->update([
                'status' => $finalStatus,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            logger()->error('purchase_goods_price.import.exception', [
                'import_batch_id' => $batch->id,
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $batch->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, string>  $headerMap  canonical header => column letter
     */
    private function processChunk(
        ImportBatch $batch,
        string $fullPath,
        int $sheetIndex,
        string $sheetName,
        int $startRow,
        int $endRow,
        string $format,
        array $headerMap,
    ): void {
        if ($format === self::FORMAT_UNKNOWN) {
            return;
        }

        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadFilter($this->spreadsheetChunkReadFilter($startRow, $endRow));

        $spreadsheet = $reader->load($fullPath);
        $sheet = $spreadsheet->getActiveSheet();

        for ($rowNumber = $startRow; $rowNumber <= $endRow; $rowNumber++) {
            if ($format === self::FORMAT_STANDARD) {
                $rawData = $this->readRowByHeader($sheet, $rowNumber, $headerMap);
                $rowType = $this->detectStandardRowType($rowNumber, $rawData);
            } elseif ($format === self::FORMAT_LEGACY) {
                $rawData = $this->readLegacyRow($sheet, $rowNumber);
                $rowType = $this->detectLegacyRowType($rowNumber, $rawData);
            } else {
                continue;
            }

            $importRowId = DB::connection('procurement')->table('import_batch_rows')->insertGetId([
                'import_batch_id' => $batch->id,
                'sheet_index' => $sheetIndex,
                'sheet_name' => $sheetName,
                'row_number' => $rowNumber,
                'row_type' => $rowType,
                'row_hash' => $this->makeRowHash($rawData),
                'raw_data' => json_encode($rawData, JSON_UNESCAPED_UNICODE),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $importRow = new ImportBatchRow;
            $importRow->exists = true;
            $importRow->setRawAttributes([
                'id' => $importRowId,
                'import_batch_id' => $batch->id,
                'sheet_index' => $sheetIndex,
                'sheet_name' => $sheetName,
                'row_number' => $rowNumber,
                'row_type' => $rowType,
                'row_hash' => $this->makeRowHash($rawData),
                'raw_data' => $rawData,
                'status' => 'pending',
            ]);

            match ($rowType) {
                'header', 'empty', 'summary' => $this->markSkipped($batch, $importRow),
                'detail' => $this->importLineRow($batch, $importRow, $rawData, $format),
                default => $this->markInvalidRow($batch, $importRow, __('api.purchase_goods_price.import_row_invalid')),
            };
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    /**
     * @return array<string, mixed> column letter => value
     */
    private function readLegacyRow($sheet, int $rowNumber): array
    {
        $data = [];
        $lastColumnIndex = Coordinate::columnIndexFromString('P');

        for ($colIndex = 1; $colIndex <= $lastColumnIndex; $colIndex++) {
            $column = Coordinate::stringFromColumnIndex($colIndex);
            $value = $sheet->getCell($column.$rowNumber)->getCalculatedValue();
            if (is_string($value)) {
                $value = trim($value);
            }
            $data[$column] = $value;
        }

        return $data;
    }

    /**
     * @param  array<string, string>  $headerMap  canonical header => column letter
     * @return array<string, mixed>
     */
    private function readRowByHeader($sheet, int $rowNumber, array $headerMap): array
    {
        $data = [];

        foreach ($headerMap as $canonicalHeader => $column) {
            $value = $sheet->getCell($column.$rowNumber)->getCalculatedValue();
            if (is_string($value)) {
                $value = trim($value);
            }
            $data[$canonicalHeader] = $value;
        }

        return $data;
    }

    private function detectLegacyRowType(int $rowNumber, array $rawData): string
    {
        if ($rowNumber < self::LEGACY_FIRST_DATA_ROW) {
            return 'header';
        }

        if ($this->isEmptyRow($rawData)) {
            return 'empty';
        }

        $docDate = $this->dateValue($rawData['B'] ?? null);
        $docNo = $this->stringValue($rawData['C'] ?? null);
        $itemCode = $this->stringValue($rawData['E'] ?? null);
        $itemName = $this->stringValue($rawData['F'] ?? null);

        if ($docDate !== null && $docNo !== '' && $itemCode !== '' && $itemName !== '') {
            return 'detail';
        }

        $firstCell = $this->stringValue($rawData['A'] ?? null);
        $hasSummaryNumber = $this->numberValue($rawData['J'] ?? null) > 0
            || $this->numberValue($rawData['L'] ?? null) > 0
            || $this->numberValue($rawData['N'] ?? null) > 0;

        if ($firstCell !== '' && $hasSummaryNumber && $itemCode === '') {
            return 'summary';
        }

        $joined = mb_strtolower(implode(' ', array_filter([
            $this->stringValue($rawData['A'] ?? null),
            $this->stringValue($rawData['F'] ?? null),
        ])), 'UTF-8');

        if ($itemCode === '' && (
            str_contains($joined, 'cong')
            || str_contains($joined, 'tong')
            || str_contains($joined, 'total')
        )) {
            return 'summary';
        }

        return 'invalid';
    }

    private function detectStandardRowType(int $rowNumber, array $row): string
    {
        if ($rowNumber < self::STANDARD_FIRST_DATA_ROW) {
            return 'header';
        }

        if ($this->isEmptyRow($row)) {
            return 'empty';
        }

        $docDate = $this->dateValue($row['DocDate'] ?? null);
        $docNo = $this->stringValue($row['DocNo'] ?? null);
        $itemCode = $this->stringValue($row['ItemCode'] ?? null);
        $itemName = $this->stringValue($row['ItemName'] ?? null);

        if ($docDate !== null && $docNo !== '' && $itemCode !== '' && $itemName !== '') {
            return 'detail';
        }

        return 'invalid';
    }

    private function importLineRow(
        ImportBatch $batch,
        ImportBatchRow $importRow,
        array $rawData,
        string $format,
    ): void {
        $rawDocDate = $format === self::FORMAT_STANDARD
            ? ($rawData['DocDate'] ?? null)
            : ($rawData['B'] ?? null);

        $data = $format === self::FORMAT_STANDARD
            ? $this->mapStandardRow($rawData)
            : $this->mapLegacyRow($rawData);

        $errors = $this->validatePurchaseGoodsPriceLine($data, $rawDocDate);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->createError($batch, $importRow, $error);
            }

            DB::connection('procurement')->table('import_batch_rows')
                ->where('id', (int) $importRow->id)
                ->update(['status' => 'invalid', 'updated_at' => now()]);
            DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('processed_rows');
            DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('failed_rows');

            return;
        }

        DB::connection('procurement')->table('goods_purchase_value_statements')->insert(array_merge([
            'import_batch_id' => $batch->id,
            'import_batch_row_id' => $importRow->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $data));

        DB::connection('procurement')->table('import_batch_rows')
            ->where('id', (int) $importRow->id)
            ->update(['status' => 'imported', 'updated_at' => now()]);
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('processed_rows');
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('success_rows');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function validatePurchaseGoodsPriceLine(array $data, mixed $rawDocDate = null): array
    {
        $errors = [];

        if (empty($data['doc_date'])) {
            $hasRawDate = $rawDocDate !== null && $this->stringValue($rawDocDate) !== '';
            $errors[] = [
                'attribute' => 'doc_date',
                'column_name' => __('api.purchase_goods_price.columns.doc_date'),
                'error_code' => $hasRawDate ? 'INVALID_DATE' : 'REQUIRED',
                'message' => $hasRawDate
                    ? __('validation.fields.purchase_goods_price.doc_date_invalid')
                    : __('validation.fields.purchase_goods_price.doc_date_required'),
                'value' => $hasRawDate ? $this->stringValue($rawDocDate) : null,
            ];
        }

        if (empty($data['doc_no'])) {
            $errors[] = [
                'attribute' => 'doc_no',
                'column_name' => __('api.purchase_goods_price.columns.doc_no'),
                'error_code' => 'REQUIRED',
                'message' => __('validation.fields.purchase_goods_price.doc_no_required'),
                'value' => null,
            ];
        }

        if (empty($data['item_code'])) {
            $errors[] = [
                'attribute' => 'item_code',
                'column_name' => __('api.purchase_goods_price.columns.item_code'),
                'error_code' => 'REQUIRED',
                'message' => __('validation.fields.purchase_goods_price.item_code_required'),
                'value' => null,
            ];
        }

        if (empty($data['item_name'])) {
            $errors[] = [
                'attribute' => 'item_name',
                'column_name' => __('api.purchase_goods_price.columns.item_name'),
                'error_code' => 'REQUIRED',
                'message' => __('validation.fields.purchase_goods_price.item_name_required'),
                'value' => null,
            ];
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $row  column letter => value
     * @return array<string, mixed>
     */
    private function mapLegacyRow(array $row): array
    {
        return [
            'source_id' => null,
            'source_row_id' => null,
            'doc_date' => $this->dateValue($row['B'] ?? null),
            'doc_no' => $this->stringValue($row['C'] ?? null),
            'doc_code' => $this->nullableString($row['A'] ?? null),
            'doc_group' => null,
            'business_code' => null,
            'invoice_no' => $this->nullableString($row['D'] ?? null),
            'attached_doc_no' => null,
            'invoice_ref_no' => $this->nullableString($row['D'] ?? null),
            'doc_serial_no' => null,
            'description' => null,
            'description_ref' => $this->nullableString($row['P'] ?? null),
            'currency_code' => null,
            'exchange_rate' => '1',
            'supplier_id' => null,
            'supplier_code' => $this->nullableString($row['H'] ?? null),
            'supplier_name' => $this->nullableString($row['I'] ?? null),
            'person' => null,
            'trans_code' => null,
            'expense_category_id' => null,
            'department_id' => null,
            'employee_id' => null,
            'item_id' => null,
            'item_code' => $this->stringValue($row['E'] ?? null),
            'item_name' => $this->stringValue($row['F'] ?? null),
            'unit_name' => $this->nullableString($row['G'] ?? null),
            'warehouse_id' => null,
            'tax_code' => null,
            'product_id' => null,
            'product_code' => null,
            'product_name' => null,
            'product_file_no' => null,
            'purchase_order_id' => null,
            'quantity' => $this->numberValue($row['J'] ?? null),
            'unit_cost' => $this->numberValue($row['K'] ?? null),
            'original_unit_cost' => '0',
            'unit_price' => '0',
            'original_unit_price' => '0',
            'amount' => $this->numberValue($row['L'] ?? null),
            'amount2' => '0',
            'amount3' => '0',
            'amount4' => '0',
            'amount5' => '0',
            'expense_amount' => $this->numberValue($row['M'] ?? null),
            'original_amount' => '0',
            'original_amount2' => '0',
            'original_amount3' => '0',
            'original_expense_amount' => '0',
            'trans_cost' => '0',
            'trans_amount' => '0',
            'total_cost' => $this->numberValue($row['O'] ?? null),
            'total_amount' => $this->numberValue($row['N'] ?? null),
            'stt' => null,
            'delivered_gift_quantity' => '0',
            'gift_item_id' => null,
            'note' => $this->nullableString($row['P'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row  canonical header => value
     * @return array<string, mixed>
     */
    private function mapStandardRow(array $row): array
    {
        $invoiceNo = $this->nullableString($row['InvoiceNo'] ?? null);
        $attachedDocNo = $this->nullableString($row['AtchDocNo'] ?? null);
        $description = $this->nullableString($row['Description'] ?? null);

        return [
            'source_id' => $this->nullableString($row['Id'] ?? null),
            'source_row_id' => $this->nullableString($row['RowId'] ?? null),
            'doc_date' => $this->dateValue($row['DocDate'] ?? null),
            'doc_no' => $this->stringValue($row['DocNo'] ?? null),
            'doc_code' => $this->nullableString($row['DocCode'] ?? null),
            'doc_group' => $this->nullableString($row['DocGroup'] ?? null),
            'business_code' => $this->nullableString($row['Ma_NVu'] ?? null),
            'description' => $description,
            'description_ref' => $description,
            'invoice_no' => $invoiceNo,
            'attached_doc_no' => $attachedDocNo,
            'invoice_ref_no' => $invoiceNo ?: $attachedDocNo,
            'doc_serial_no' => $this->nullableString($row['DocSerialNo'] ?? null),
            'currency_code' => $this->nullableString($row['CurrencyCode'] ?? null),
            'exchange_rate' => $this->numberValue($row['ExchangeRate'] ?? 1),
            'supplier_id' => $this->nullableString($row['CustomerId'] ?? null),
            'supplier_code' => $this->nullableString($row['CustomerCode'] ?? null),
            'supplier_name' => $this->nullableString($row['CustomerName'] ?? null),
            'person' => $this->nullableString($row['Person'] ?? null),
            'trans_code' => $this->nullableString($row['TransCode'] ?? null),
            'expense_category_id' => $this->nullableString($row['ExpenseCatgId'] ?? null),
            'department_id' => $this->nullableString($row['DeptId'] ?? null),
            'employee_id' => $this->nullableString($row['EmployeeId'] ?? null),
            'item_id' => $this->nullableString($row['ItemId'] ?? null),
            'item_code' => $this->stringValue($row['ItemCode'] ?? null),
            'item_name' => $this->stringValue($row['ItemName'] ?? null),
            'unit_name' => $this->nullableString($row['Unit'] ?? null),
            'warehouse_id' => $this->nullableString($row['WarehouseId'] ?? null),
            'tax_code' => $this->nullableString($row['TaxCode'] ?? null),
            'product_id' => $this->nullableString($row['ProductId'] ?? null),
            'product_code' => $this->nullableString($row['ProductCode'] ?? null),
            'product_name' => $this->nullableString($row['ProductName'] ?? null),
            'product_file_no' => $this->nullableString($row['ProductFileNo'] ?? null),
            'purchase_order_id' => $this->nullableString($row['BizDocId_PO'] ?? null),
            'quantity' => $this->numberValue($row['Quantity'] ?? null),
            'unit_cost' => $this->numberValue($row['UnitCost'] ?? null),
            'original_unit_cost' => $this->numberValue($row['OriginalUnitCost'] ?? null),
            'unit_price' => $this->numberValue($row['UnitPrice'] ?? null),
            'original_unit_price' => $this->numberValue($row['OriginalUnitPrice'] ?? null),
            'amount' => $this->numberValue($row['Amount'] ?? null),
            'amount2' => $this->numberValue($row['Amount2'] ?? null),
            'amount3' => $this->numberValue($row['Amount3'] ?? null),
            'amount4' => $this->numberValue($row['Amount4'] ?? null),
            'amount5' => $this->numberValue($row['Amount5'] ?? null),
            'expense_amount' => $this->numberValue($row['ExpenseAmount'] ?? null),
            'original_amount' => $this->numberValue($row['OriginalAmount'] ?? null),
            'original_amount2' => $this->numberValue($row['OriginalAmount2'] ?? null),
            'original_amount3' => $this->numberValue($row['OriginalAmount3'] ?? null),
            'original_expense_amount' => $this->numberValue($row['OriginalExpenseAmount'] ?? null),
            'trans_cost' => $this->numberValue($row['TransCost'] ?? null),
            'trans_amount' => $this->numberValue($row['TransAmount'] ?? null),
            'total_cost' => $this->numberValue($row['TotalCost'] ?? null),
            'total_amount' => $this->numberValue($row['TotalAmount'] ?? null),
            'stt' => $this->nullableString($row['Stt'] ?? null),
            'delivered_gift_quantity' => $this->numberValue($row['DeliveredGiftQuantity'] ?? null),
            'gift_item_id' => $this->nullableString($row['GiftItemId'] ?? null),
            'note' => null,
        ];
    }

    private function markSkipped(ImportBatch $batch, ImportBatchRow $importRow): void
    {
        DB::connection('procurement')->table('import_batch_rows')
            ->where('id', (int) $importRow->id)
            ->update(['status' => 'skipped', 'updated_at' => now()]);
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('processed_rows');
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('skipped_rows');
    }

    private function markInvalidRow(ImportBatch $batch, ImportBatchRow $importRow, string $message): void
    {
        $this->createError($batch, $importRow, [
            'attribute' => 'row',
            'column_name' => null,
            'error_code' => 'INVALID_ROW',
            'message' => $message,
            'value' => null,
        ]);

        DB::connection('procurement')->table('import_batch_rows')
            ->where('id', (int) $importRow->id)
            ->update(['status' => 'invalid', 'updated_at' => now()]);
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('processed_rows');
        DB::connection('procurement')->table('import_batches')->where('id', (int) $batch->id)->increment('failed_rows');
    }

    private function createError(ImportBatch $batch, ImportBatchRow $importRow, array $error): void
    {
        DB::connection('procurement')->table('import_batch_errors')->insert([
            'import_batch_id' => $batch->id,
            'import_batch_row_id' => $importRow->id,
            'row_number' => $importRow->row_number,
            'attribute' => $error['attribute'] ?? null,
            'column_name' => $error['column_name'] ?? null,
            'error_code' => $error['error_code'] ?? 'VALIDATION',
            'severity' => 'error',
            'message' => $error['message'] ?? '',
            'value' => isset($error['value']) ? (string) $error['value'] : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function isEmptyRow(array $rawData): bool
    {
        foreach ($rawData as $value) {
            if ($value === null) {
                continue;
            }
            if (is_string($value) && trim($value) === '') {
                continue;
            }
            if (is_string($value) && in_array(strtolower(trim($value)), ['null'], true)) {
                continue;
            }

            return false;
        }

        return true;
    }

    private function makeRowHash(array $rawData): string
    {
        return hash('sha256', json_encode($rawData, JSON_UNESCAPED_UNICODE));
    }

    private function stringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $trimmed = trim((string) $value);

        if ($trimmed === '' || in_array(strtolower($trimmed), ['null'], true)) {
            return '';
        }

        return $trimmed;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value === '' ? null : $value;
    }

    private function numberValue(mixed $value): string
    {
        if ($value === null) {
            return '0';
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || in_array(strtolower($trimmed), ['null'], true)) {
                return '0';
            }
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        $value = trim((string) $value);
        $value = str_replace(' ', '', $value);

        $hasComma = str_contains($value, ',');
        $hasDot = str_contains($value, '.');

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($value, ',');
            $lastDot = strrpos($value, '.');

            if ($lastComma > $lastDot) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($hasComma) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (string) $value : '0';
    }

    private function dateValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || in_array(strtolower($trimmed), ['null'], true)) {
                return null;
            }
            $value = $trimmed;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_numeric($value)) {
            $number = (float) $value;

            if ($number > 0 && $number < 100000) {
                try {
                    return Date::excelToDateTimeObject($number)
                        ->format('Y-m-d');
                } catch (\Throwable) {
                    return null;
                }
            }

            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{5,}-\d{1,2}-\d{1,2}$/', $value)) {
            return null;
        }

        $formats = [
            'd/m/Y',
            'd/m/y',
            'd-m-Y',
            'd-m-y',
            'Y-m-d',
            'Y/m/d',
        ];

        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);
            $errors = \DateTime::getLastErrors();

            $hasNoErrors = $errors === false
                || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);

            if ($date instanceof \DateTimeInterface && $hasNoErrors) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function detectFormat(string $fullPath, string $sheetName): string
    {
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadFilter($this->spreadsheetChunkReadFilter(1, 10));

        $spreadsheet = $reader->load($fullPath);
        $sheet = $spreadsheet->getActiveSheet();

        $row1Headers = [];

        for ($colIndex = 1; $colIndex <= 100; $colIndex++) {
            $column = Coordinate::stringFromColumnIndex($colIndex);
            $value = $sheet->getCell($column.'1')->getCalculatedValue();
            $normalized = $this->normalizeHeaderText($value);

            if ($normalized !== '') {
                $row1Headers[] = $normalized;
            }
        }

        $standardScore = $this->scoreStandardHeaders($row1Headers);
        $hasRequiredStandard =
            in_array('docdate', $row1Headers, true)
            && in_array('docno', $row1Headers, true)
            && in_array('itemcode', $row1Headers, true)
            && in_array('itemname', $row1Headers, true);

        if ($hasRequiredStandard || $standardScore >= 6) {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            return self::FORMAT_STANDARD;
        }

        $isLegacy = $this->isLegacySheet($sheet);

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $isLegacy
            ? self::FORMAT_LEGACY
            : self::FORMAT_UNKNOWN;
    }

    /**
     * @param  list<string>  $row1Headers
     */
    private function scoreStandardHeaders(array $row1Headers): int
    {
        $score = 0;

        foreach (self::STANDARD_SCORE_MARKERS as $marker) {
            if (in_array($marker, $row1Headers, true)) {
                $score++;
            }
        }

        return $score;
    }

    private function isLegacySheet($sheet): bool
    {
        $found = [];

        for ($row = 1; $row <= 10; $row++) {
            for ($colIndex = 1; $colIndex <= 16; $colIndex++) {
                $column = Coordinate::stringFromColumnIndex($colIndex);
                $normalized = $this->normalizeHeaderText(
                    $sheet->getCell($column.$row)->getCalculatedValue()
                );

                if ($normalized !== '') {
                    $found[$normalized] = true;
                }
            }
        }

        $matchedGroups = 0;

        foreach (self::LEGACY_HEADER_GROUPS as $aliases) {
            foreach ($aliases as $alias) {
                if (isset($found[$alias])) {
                    $matchedGroups++;
                    break;
                }
            }
        }

        return $matchedGroups >= 6;
    }

    private function normalizeSheetName(string $name): string
    {
        return $this->normalizeHeaderText($name);
    }

    /**
     * @param  array<int, array<string, mixed>>  $worksheetInfos
     * @return array<int, array<string, mixed>>
     */
    private function prioritizeWorksheetInfos(array $worksheetInfos): array
    {
        usort($worksheetInfos, function (array $a, array $b): int {
            $target = 'bangkegiamuahanghoa';

            $aName = $this->normalizeSheetName((string) ($a['worksheetName'] ?? ''));
            $bName = $this->normalizeSheetName((string) ($b['worksheetName'] ?? ''));

            $aPriority = $aName === $target ? 0 : 1;
            $bPriority = $bName === $target ? 0 : 1;

            return $aPriority <=> $bPriority;
        });

        return $worksheetInfos;
    }

    /**
     * @param  array<int, array<string, mixed>>  $worksheetInfos
     * @return array<string, mixed>|null
     */
    private function findTargetWorksheetInfo(array $worksheetInfos): ?array
    {
        $target = 'bangkegiamuahanghoa';

        foreach ($worksheetInfos as $info) {
            $name = $this->normalizeSheetName((string) ($info['worksheetName'] ?? ''));
            if ($name === $target) {
                return $info;
            }
        }

        return null;
    }

    private function normalizeHeaderText(mixed $value): string
    {
        $value = trim((string) $value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace(['đ', 'Đ'], ['d', 'd'], $value);

        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        if ($converted !== false) {
            $value = $converted;
        }

        return preg_replace('/[^a-z0-9]/', '', $value) ?? '';
    }

    /**
     * @return array<string, string> canonical header => column letter
     */
    private function buildHeaderMapFromFile(string $fullPath, string $sheetName): array
    {
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheetName]);

        $spreadsheet = $reader->load($fullPath);
        $sheet = $spreadsheet->getActiveSheet();

        $headerMap = [];
        $highestColumn = $sheet->getHighestColumn();
        $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

        for ($colIndex = 1; $colIndex <= $highestColumnIndex; $colIndex++) {
            $column = Coordinate::stringFromColumnIndex($colIndex);
            $rawHeader = trim((string) $sheet->getCell($column.'1')->getCalculatedValue());

            if ($rawHeader === '') {
                continue;
            }

            $normalized = $this->normalizeHeaderText($rawHeader);
            $canonical = $this->resolveCanonicalHeader($normalized, $rawHeader);

            if (! isset($headerMap[$canonical])) {
                $headerMap[$canonical] = $column;
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $headerMap;
    }

    private function resolveCanonicalHeader(string $normalized, string $rawHeader): string
    {
        if ($normalized === '') {
            return $rawHeader;
        }

        foreach (self::STANDARD_CANONICAL_ALIASES as $canonical => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $canonical;
            }

            if ($this->normalizeHeaderText($canonical) === $normalized) {
                return $canonical;
            }
        }

        return $rawHeader;
    }

    private function spreadsheetChunkReadFilter(int $startRow, int $endRow): IReadFilter
    {
        return new class($startRow, $endRow) implements IReadFilter
        {
            public function __construct(
                private int $startRow,
                private int $endRow,
            ) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->startRow && $row <= $this->endRow;
            }
        };
    }
}
