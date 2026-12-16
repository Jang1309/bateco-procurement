<?php

namespace Tests\Unit\QuoteManagement;

use App\Notifications\QuoteManagement\QuotationSentToSupplierNotification;
use App\Repositories\UserRepository;
use App\Services\LookupService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationService;
use App\Services\QuoteManagement\QuotationTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class QuotationTemplateAttachmentTest extends TestCase
{
    public function test_supplier_email_contains_its_own_importable_workbook_with_dropdowns(): void
    {
        $quotations = Mockery::mock(QuotationService::class);
        $quotations->shouldReceive('listQuotationItemsForReply')->with(31, 42, ['page' => 1, 'per_page' => 200])->times(10)
            ->andReturn(['total' => 4, 'currency' => ['code' => 'USD', 'exchange_rate' => 25000.0], 'items' => [
                [
                    'id' => 10, 'item_name' => 'Valve', 'can_respond' => true,
                    'request_pakd_remark' => 'Include certificate',
                    'status_label' => 'Returned to supplier', 'return_reason' => 'Confirm warranty',
                ],
                ['id' => 11, 'item_name' => 'Pump', 'can_respond' => true],
                ['id' => 13, 'item_name' => 'Filter', 'can_respond' => true],
                ['id' => 12, 'item_name' => 'Closed', 'can_respond' => false],
            ]]);
        $quotations->shouldReceive('findForSupplier')->with(31, 42)->andReturn([
            'quotation_request_code' => 'RFQ-31', 'quotation_code' => 'QR-31', 'company_code' => '0101',
            'expired_date' => '2026-12-31', 'person_in_charge_username' => 'Buyer',
        ]);

        $lookups = Mockery::mock(LookupService::class, [Mockery::mock(UserRepository::class)])->makePartial();
        $lookups->shouldReceive('currencies')->andReturn([['code' => 'VND'], ['code' => 'EUR'], ['code' => 'USD']]);
        $lookups->shouldReceive('taxes')->with('en')->once()->andReturn([
            ['code' => 'VAT10', 'name' => 'VAT 10%', 'rate' => 0.10],
            ['code' => 'V10', 'name' => 'VAT 10% with fees', 'rate' => 10.0],
            ['code' => 'VAT0', 'name' => 'VAT 0%', 'rate' => 0.0],
            ['code' => 'N05', 'name' => 'Thuế GTGT hàng nhập khẩu 5%', 'rate' => 0.05],
        ]);
        $lookups->shouldReceive('taxes')->with('vi')->times(8)->andReturn([
            ['code' => 'VAT10', 'name' => 'Thuế GTGT 10%', 'rate' => 0.10],
            ['code' => 'V10', 'name' => 'Thuế GTGT 10% (có phụ phí)', 'rate' => 10.0],
        ]);
        $this->assertSame('Việt Nam', $lookups->originName('vn', 'vi'));
        $this->assertNull($lookups->originName('ZZ', 'vi'));
        $templates = new QuotationTemplateService($quotations, Mockery::mock(QuotationRequestService::class), $lookups);
        $this->app->instance(QuotationTemplateService::class, $templates);
        DB::shouldReceive('connection->table->join->where->value')->twice()->andReturn('RFQ-31');

        $queued = unserialize(serialize(new QuotationSentToSupplierNotification(
            'RFQ-31', 'QR-31', 'en', 'https://example.test/quotations', 'Buyer', 31, 42,
        )));
        $message = $queued->toMail(Notification::route('mail', 'supplier@example.test'));
        [$attachment] = $message->rawAttachments;
        $this->assertSame(['Quotation_RFQ-31.xlsx', 'Bao_gia_RFQ-31.xlsx'], array_column($message->rawAttachments, 'name'));
        $this->assertSame(QuotationTemplateService::MIME_TYPE, $attachment['options']['mime']);

        $file = tmpfile();
        $this->assertIsResource($file);
        try {
            $path = stream_get_meta_data($file)['uri'];
            fwrite($file, $attachment['data']);
            fflush($file);

            $book = IOFactory::createReader('Xlsx')->load($path);
            $sheet = $book->getSheet(0);
            $this->assertSame('ID:31', $sheet->getCell('A1')->getValue());
            $this->assertSame('REQUEST FOR QUOTATION', $sheet->getCell('C1')->getValue());
            $this->assertSame('left', $sheet->getStyle('C1')->getAlignment()->getHorizontal());
            $this->assertSame('EEF2F8', $sheet->getStyle('B5')->getFill()->getStartColor()->getRGB());
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame(['RFQ-31', 'QR-31', 'Buyer'], [$sheet->getCell('C5')->getValue(), $sheet->getCell('G5')->getValue(), $sheet->getCell('C7')->getValue()]);
            $this->assertSame([['Valve'], ['Pump'], ['Filter'], [null]], $sheet->rangeToArray('B11:B14'));
            $this->assertInputProtection(
                $sheet,
                ['W11', 'X11', 'K11', 'L11', 'O11', 'G11', 'H11', 'I11', 'T11', 'V11', 'G7', 'G8', 'W13', 'O13', 'I13'],
                ['A1', 'A11', 'B11', 'E11', 'K10', 'M11', 'N11', 'P11', 'Q11', 'Y11', 'AA11', 'G5', 'AI1', 'AD1', 'AF1', 'AG1', 'AH1'],
            );
            $this->assertSame(1, $book->getSheetCount());
            foreach (['A', 'AD', 'AF', 'AG', 'AH'] as $column) {
                $this->assertFalse($sheet->getColumnDimension($column)->getVisible());
            }

            $lastCountry = $sheet->getHighestDataRow('AF');
            foreach (['W11:W13' => '$AG$1:$AG$1', 'O11:O13' => '$AD$1:$AD$4', 'I11:I13' => '$AF$1:$AF$'.$lastCountry] as $range => $source) {
                $validation = $sheet->getDataValidationCollection()[$range];
                $this->assertSame(DataValidation::TYPE_LIST, $validation->getType());
                $this->assertSame($source, $validation->getFormula1());
                $this->assertTrue($validation->getShowDropDown());
                $this->assertTrue($validation->getAllowBlank());
                $this->assertTrue($validation->getShowErrorMessage());
                $this->assertSame(DataValidation::STYLE_STOP, $validation->getErrorStyle());
            }

            $this->assertSame([['Decline to quote']], $sheet->rangeToArray('AG1:AG1'));
            $this->assertNotEmpty($sheet->getConditionalStyles('F11:V13'));
            $this->assertNotEmpty($sheet->getConditionalStyles('X11:X13'));
            $this->assertSame([['0%'], ['5%'], ['8%'], ['10%']], $sheet->rangeToArray('AD1:AD4'));
            $countries = array_column($sheet->rangeToArray('AF1:AF'.$lastCountry), 0);
            $this->assertContains('JP - Japan', $countries);
            $this->assertContains('VN - Vietnam', $countries);

            $this->assertSame('Include certificate', $sheet->getCell('E11')->getValue());
            $this->assertSame([
                'Item name', 'Requested Bateco specification', 'Requested Bateco quantity', 'Bateco remark',
                'Item name on invoice', 'Specification', 'Manufacturer', 'Country of origin', 'Unit', 'Quantity',
                'Unit price (USD)', 'Amount (USD)', 'Amount (VND)', 'VAT rate', 'Tax amount (USD)',
                'Tax amount (VND)', 'Total after tax (USD)', 'Total after tax (VND)', 'Lead time (days)', 'Quote valid until', 'Remark',
                'Decline to quote (if applicable)', 'Decline reason',
            ], array_values(array_filter($sheet->rangeToArray('B10:AC10')[0])));
            $this->assertNull($sheet->getCell('Y11')->getValue());
            $this->assertNull($sheet->getCell('AA11')->getValue());
            $this->assertEquals(25000, $sheet->getCell('AH1')->getCalculatedValue());
            $this->assertStringNotContainsString('USD', $sheet->getStyle('M11')->getNumberFormat()->getFormatCode());
            $this->assertStringContainsString('"VND"', $sheet->getStyle('N11')->getNumberFormat()->getFormatCode());

            $this->assertNull($sheet->getCell('W11')->getValue());
            $sheet->setCellValue('K11', 2)->setCellValue('L11', 200);
            $this->assertEquals(0, $sheet->getCell('P11')->getCalculatedValue());
            $sheet->setCellValue('O11', $sheet->getCell('AD2')->getValue());
            $book->getCalculationEngine()->clearCalculationCache();
            foreach (['M11' => 400, 'N11' => 10000000, 'P11' => 20, 'Q11' => 500000, 'R11' => 420, 'S11' => 10500000] as $cell => $amount) {
                $this->assertEquals($amount, $sheet->getCell($cell)->getCalculatedValue(), $cell);
            }
            $sheet->setCellValue('O11', $sheet->getCell('AD4')->getValue());
            $sheet->setCellValue('I11', 'VN - Vietnam');
            // Display values must never affect the response read from the file.
            $sheet->setCellValue('N11', 999);
            $sheet->setCellValue('W12', 'Decline to quote')->setCellValue('X12', 'Out of stock');
            $this->assertSame('', $sheet->getCell('M12')->getCalculatedValue());
            $this->assertSame('', $sheet->getCell('Q12')->getCalculatedValue());
            $sheet->setCellValue('K13', 1)->setCellValue('L13', 200)->setCellValue('O13', 0.03);
            IOFactory::createWriter($book, 'Xlsx')->save($path);

            app()->setLocale('vi');
            $fileForUpload = new \Illuminate\Http\UploadedFile($path, $attachment['name'], test: true);
            $result = $templates->read($fileForUpload, 31, 42);
            $this->assertSame([__('api.quote_template.row_error', ['row' => 13, 'message' => __('api.quote_template.error_vat_choice')])], $result['errors']);
            $this->assertSame(['code' => 'USD', 'rate' => 25000.0], $result['currency']);
            $this->assertSame(2.0, $result['items'][0]['moq']);
            $this->assertSame(200.0, $result['items'][0]['unit_price_before_tax']);
            $this->assertSame(10.0, $result['items'][0]['vat_rate']);
            $this->assertArrayNotHasKey('status', $result['items'][0]);
            $this->assertArrayNotHasKey('currency', $result['items'][0]);
            $this->assertSame('V10', $result['items'][0]['tax_code']);
            $this->assertSame('Thuế GTGT 10% (có phụ phí)', $result['items'][0]['tax_name']);
            $this->assertSame('VN', $result['items'][0]['origin']);

            $this->assertSame(['row' => 12, 'id' => 11, 'response_type' => 'no_quote', 'no_quote_reason' => 'Out of stock'], $result['items'][1]);

            $book->disconnectWorksheets();
            // Previously issued layouts remain importable, including the ones with extra VND columns.
            $fullFields = 'no item_name requirement unit request_quantity request_remark';
            $amountFields = 'moq unit_price_before_tax subtotal subtotal_vnd tax_name vat_rate tax_amount tax_amount_vnd';
            $detailFields = 'lead_time_days origin manufacturer specification remark status';
            $extraFields = 'return_reason total_after_tax total_after_tax_vnd currency exchange_rate';
            $layouts = [
                'item_name requirement unit request_quantity request_remark decline no_quote_reason moq unit_price_before_tax subtotal tax_name vat_rate tax_amount specification manufacturer origin lead_time_days remark status return_reason',
                'item_name requirement unit request_quantity request_remark decline no_quote_reason moq unit_price_before_tax subtotal subtotal_vnd tax_name vat_rate tax_amount tax_amount_vnd specification manufacturer origin lead_time_days remark status return_reason',
                "$fullFields decline no_quote_reason $amountFields $detailFields $extraFields",
                "$fullFields response_type $amountFields $detailFields no_quote_reason $extraFields",
                'no item_name requirement unit request_quantity response_type moq unit_price_before_tax tax_name vat_rate lead_time_days origin manufacturer specification remark no_quote_reason',
                'no item_name requirement unit request_quantity moq unit_price_before_tax tax_name vat_rate lead_time_days origin manufacturer specification remark no_quote_reason',
                'no item_name requirement unit request_quantity moq unit_price_before_tax vat_rate lead_time_days origin manufacturer specification remark no_quote_reason',
            ];
            foreach ($layouts as $layout) {
                $this->writePreviousTemplate($path, explode(' ', $layout));
                $previous = $templates->read($fileForUpload, 31, 42);
                $this->assertSame([], $previous['errors']);
                $this->assertNull($previous['currency']);
                if (! str_contains($layout, 'tax_name')) {
                    $this->assertSame(7.0, $previous['items'][0]['vat_rate']);
                    $this->assertArrayNotHasKey('tax_code', $previous['items'][0]);
                } else {
                    // Same answers; only the row numbers and the newer columns differ.
                    $withoutRow = static fn (array $items): array => array_map(static fn (array $item): array => array_diff_key($item, ['row' => 0, 'invoice_item_name' => 0, 'quote_valid_until' => 0]), $items);
                    $this->assertSame($withoutRow($result['items']), $withoutRow($previous['items']));
                }
            }
        } finally {
            fclose($file);
        }
    }

    /** @param list<string> $editable @param list<string> $locked */
    private function assertInputProtection(Worksheet $sheet, array $editable, array $locked): void
    {
        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertFalse($sheet->getProtection()->getSelectUnlockedCells());
        $this->assertTrue($sheet->getProtection()->getFormatColumns());
        foreach ($editable as $cell) {
            $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle($cell)->getProtection()->getLocked(), $cell);
        }
        foreach ($locked as $cell) {
            $this->assertSame(Protection::PROTECTION_PROTECTED, $sheet->getStyle($cell)->getProtection()->getLocked(), $cell);
        }
    }

    /** @param list<string> $fields */
    private function writePreviousTemplate(string $path, array $fields): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'ID:31')->setCellValue('A2', 10)->setCellValue('A3', 11);
        $quoted = ['response_type' => 'Quote', 'moq' => 2, 'unit_price_before_tax' => 200, 'tax_name' => 'VAT 10% with fees [V10]', 'vat_rate' => 7, 'origin' => 'VN'];
        $declined = ['response_type' => 'Decline to quote', 'decline' => 'Decline to quote', 'no_quote_reason' => 'Out of stock'];
        foreach ($fields as $index => $field) {
            $column = Coordinate::stringFromColumnIndex($index + 2);
            $sheet->setCellValue($column.'1', __('api.quote_template.col_'.$field, [], 'en'));
            $sheet->setCellValue($column.'2', $quoted[$field] ?? null);
            $sheet->setCellValue($column.'3', $declined[$field] ?? null);
        }
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $book->disconnectWorksheets();
    }

    public function test_vnd_template_has_only_the_web_columns_and_no_conversion_columns(): void
    {
        $quotations = Mockery::mock(QuotationService::class);
        $quotations->shouldReceive('listQuotationItemsForReply')->with(31, 42, ['page' => 1, 'per_page' => 200])->twice()
            ->andReturn([
                'total' => 1,
                'currency' => ['code' => 'VND', 'exchange_rate' => 1.0],
                'items' => [['id' => 10, 'item_name' => 'Valve', 'can_respond' => true]],
            ]);
        $quotations->shouldReceive('findForSupplier')->with(31, 42)->andReturn([
            'quotation_request_code' => 'RFQ-31', 'quotation_code' => 'QR-31', 'company_code' => '0101',
            'expired_date' => '2026-12-31', 'person_in_charge_username' => 'Buyer',
        ]);
        $lookups = Mockery::mock(LookupService::class, [Mockery::mock(UserRepository::class)])->makePartial();
        $lookups->shouldReceive('currencies')->andReturn([['code' => 'VND'], ['code' => 'EUR'], ['code' => 'USD']]);
        $lookups->shouldReceive('taxes')->twice()->andReturn([]);
        $templates = new QuotationTemplateService($quotations, Mockery::mock(QuotationRequestService::class), $lookups);
        DB::shouldReceive('connection->table->join->where->value')->once()->andReturn('RFQ-31');
        $attachment = $templates->attachmentForSupplier(31, 42, 'vi');

        $file = tmpfile();
        $this->assertIsResource($file);
        try {
            $path = stream_get_meta_data($file)['uri'];
            fwrite($file, $attachment['data']);
            fflush($file);
            $book = IOFactory::createReader('Xlsx')->load($path);
            $sheet = $book->getSheet(0);
            $this->assertInputProtection(
                $sheet,
                ['T11', 'U11', 'K11', 'L11', 'N11', 'G11', 'H11', 'I11', 'Q11', 'S11', 'G7', 'G8'],
                ['A11', 'B11', 'E11', 'K10', 'M11', 'O11', 'V11', 'X11', 'AG1'],
            );
            $headers = $sheet->rangeToArray('B10:AC10', null, true)[0];
            $this->assertSame([
                'Tên hàng', 'Thông số kỹ thuật Bateco yêu cầu', 'Số lượng Bateco yêu cầu', 'Ghi chú Bateco',
                'Tên hàng xuất hoá đơn', 'Thông số kỹ thuật', 'Hãng sản xuất', 'Xuất xứ', 'ĐVT', 'Số lượng',
                'Đơn giá VND', 'Thành tiền VND', 'Loại thuế', 'Tiền thuế VND', 'Thành tiền sau thuế VND',
                'Thời gian giao (ngày)', 'Thời hạn hiệu lực báo giá', 'Ghi chú', 'Từ chối báo giá (nếu có)', 'Lý do từ chối báo giá',
            ], array_values(array_filter($headers)));
            $this->assertNull($sheet->getCell('AH1')->getValue());
            $sheet->setCellValue('K11', 2)->setCellValue('L11', 100000);
            $this->assertEquals(200000, $sheet->getCell('M11')->getCalculatedValue());
            $this->assertEquals(0, $sheet->getCell('O11')->getCalculatedValue());
            IOFactory::createWriter($book, 'Xlsx')->save($path);

            $result = $templates->read(new \Illuminate\Http\UploadedFile($path, $attachment['name'], test: true), 31, 42);
            $this->assertSame([], $result['errors']);
            $this->assertSame(100000.0, $result['items'][0]['unit_price_before_tax']);
            $book->disconnectWorksheets();
        } finally {
            fclose($file);
        }
    }

    public function test_supplier_picks_currency_and_vat_rate_in_the_file(): void
    {
        $item = static fn (int $id): array => ['id' => $id, 'item_name' => 'Item '.$id, 'can_respond' => true];
        $quotations = Mockery::mock(QuotationService::class);
        $quotations->shouldReceive('listQuotationItemsForReply')->andReturn([
            'total' => 6, 'currency' => ['code' => 'VND', 'exchange_rate' => 1.0], 'items' => [
                // Bateco gave line 1 a unit and left line 2 to the supplier.
                $item(1) + QuotationRequestService::unitFields('Cái', 'Hộp'),
                $item(2) + QuotationRequestService::unitFields(' ', null),
                ...array_map($item, [3, 4]),
                // Lines that already carry an import tax and a rate suppliers can no longer pick.
                $item(5) + ['tax_code' => 'N10'],
                $item(6) + ['tax_code' => 'T03'],
            ],
        ]);
        $quotations->shouldReceive('findForSupplier')->andReturn([]);
        $lookups = Mockery::mock(LookupService::class, [Mockery::mock(UserRepository::class)])->makePartial();
        $lookups->shouldReceive('currencies')->andReturn([['code' => 'VND'], ['code' => 'USD']]);
        $lookups->shouldReceive('taxes')->andReturn([
            ['code' => 'N10', 'name' => 'Import 10%', 'rate' => 0.1],
            ['code' => 'T03', 'name' => 'Direct 3%', 'rate' => 0.03],
            ['code' => 'V10', 'name' => 'Input 10%', 'rate' => 0.1],
        ]);
        $templates = new QuotationTemplateService($quotations, Mockery::mock(QuotationRequestService::class), $lookups);
        DB::shouldReceive('connection->table->join->where->value')->andReturn('RFQ-31');

        $file = tmpfile();
        $this->assertIsResource($file);
        try {
            $path = stream_get_meta_data($file)['uri'];
            file_put_contents($path, $templates->attachmentForSupplier(31, 42, 'vi')['data']);
            $book = IOFactory::createReader('Xlsx')->load($path);
            $sheet = $book->getSheet(0);
            foreach (range(11, 16) as $row) {
                $sheet->setCellValue('K'.$row, 54)->setCellValue('L'.$row, 216.7);
            }
            $this->assertSame('Cái', $sheet->getCell('J11')->getValue());
            $this->assertSame([Protection::PROTECTION_PROTECTED, Protection::PROTECTION_UNPROTECTED], array_map(
                static fn (string $cell): string => $sheet->getStyle($cell)->getProtection()->getLocked(), ['J11', 'J12'],
            ));
            $sheet->setCellValue('J11', 'Thùng')->setCellValue('J12', ' Bộ ');
            $sheet->setCellValue('F11', ' Vòng bi SKF ')->setCellValue('N11', 0.1);
            $sheet->setCellValue('R11', 46387)->setCellValue('R12', '5/1/2027');
            $this->assertSame(['10%', '3%'], [$sheet->getCell('N15')->getFormattedValue(), $sheet->getCell('N16')->getFormattedValue()]);
            // Pasted values skip Excel's own check.
            $sheet->setCellValue('N12', 10)->setCellValue('N13', 0.07)->setCellValueExplicit('N14', '10%', 's');
            // The loaded workbook still reads its logo from $path, so write elsewhere.
            $filled = tmpfile();
            $filledPath = stream_get_meta_data($filled)['uri'];
            $read = function (?string $currency, mixed $rate) use ($book, $sheet, $filledPath, $templates): array {
                $sheet->setCellValue('G7', $currency)->setCellValue('G8', $rate);
                IOFactory::createWriter($book, 'Xlsx')->save($filledPath);

                return $templates->read(new \Illuminate\Http\UploadedFile($filledPath, 'a.xlsx', test: true), 31, 42);
            };

            app()->setLocale('vi');
            $result = $read('USD', 22727);
            $this->assertSame('Đơn giá USD', $sheet->getCell('L10')->getCalculatedValue());
            $this->assertEqualsWithDelta(1170.18, $sheet->getCell('O11')->getCalculatedValue(), 0.001);
            $this->assertSame(['code' => 'USD', 'rate' => 22727.0], $result['currency']);
            $this->assertSame('Vòng bi SKF', $result['items'][0]['invoice_item_name']);
            $this->assertArrayNotHasKey('unit', $result['items'][0]);
            $this->assertSame('Bộ', $result['items'][1]['unit']);
            $this->assertSame(['2026-12-31', '2027-01-05', null, null, null], array_column($result['items'], 'quote_valid_until'));
            $this->assertSame([[1, 'V10', 10.0], [2, 'V10', 10.0], [4, 'V10', 10.0], [5, 'N10', 10.0], [6, 'T03', 3.0]], array_map(
                static fn (array $line): array => [$line['id'], $line['tax_code'], $line['vat_rate']], $result['items'],
            ));
            $this->assertSame([
                __('api.quote_template.row_error', ['row' => 13, 'message' => __('api.quote_template.error_vat_choice')]),
            ], $result['errors']);
            $this->assertSame(['code' => 'VND', 'rate' => null], $read('VND', null)['currency']);
            foreach (['30 ngày', 30, '31/2/2027'] as $notADate) {
                $sheet->setCellValue('R11', $notADate);
                $this->assertContains(__('api.quote_template.row_error', ['row' => 11, 'message' => __('api.quote_template.error_valid_until')]), $read('USD', 22727)['errors']);
            }

            foreach ([['USD', null], ['USD', 0], ['VND', 22727], ['XXX', 5], [null, null]] as [$currency, $rate]) {
                try {
                    $read($currency, $rate);
                    $this->fail('Accepted '.json_encode([$currency, $rate]));
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                    $this->assertSame(422, $e->getStatusCode());
                }
            }

            // Files with the decline columns before the quantity were already sent out.
            $old = new Spreadsheet;
            $old->getActiveSheet()->setCellValue('A1', 'ID:31')->fromArray([
                'Tên hàng', 'Thông số kỹ thuật Bateco yêu cầu', 'ĐVT', 'Số lượng Bateco yêu cầu', 'Ghi chú Bateco',
                'Từ chối (nếu có)', 'Lý do không báo giá', 'Số lượng', 'Đơn giá VND', 'Thành tiền VND', 'VAT (Tên)', 'VAT (%)',
                'Tiền thuế VND', 'Thông số kỹ thuật', 'Hãng sản xuất', 'Xuất xứ', 'Thời gian giao (ngày)', 'Ghi chú',
            ], null, 'B10')->fromArray([[1, null, null, null, null, null, null, null, 5, 900], [2, null, null, null, null, null, 'Từ chối báo giá', 'Hết hàng']], null, 'A11');
            IOFactory::createWriter($old, 'Xlsx')->save($filledPath);
            $result = $templates->read(new \Illuminate\Http\UploadedFile($filledPath, 'a.xlsx', test: true), 31, 42);
            $this->assertSame([], $result['errors']);
            $this->assertArrayNotHasKey('invoice_item_name', $result['items'][0]);
            $this->assertSame([5.0, 900.0, 'Hết hàng'], [$result['items'][0]['moq'], $result['items'][0]['unit_price_before_tax'], $result['items'][1]['no_quote_reason']]);

            // Files issued before the currency list existed keep the currency chosen on the portal.
            $sheet->setCellValue('AI1', null);
            $this->assertNull($read('VND', null)['currency']);
            $book->disconnectWorksheets();
        } finally {
            fclose($file);
        }
    }

    public function test_new_template_requires_a_consistent_response_for_each_filled_line(): void
    {
        $rows = [
            2 => ['A' => 2, 'H' => 1, 'I' => 30],
            3 => ['A' => 3, 'G' => 'Từ chối báo giá'],
            4 => ['A' => 4, 'G' => 'Từ chối báo giá', 'H' => '0', 'Q' => 'Hết hàng'],
            5 => ['A' => 5, 'G' => 'Báo giá', 'H' => 1, 'I' => 30, 'Q' => 'Hết hàng'],
            6 => ['A' => 6, 'G' => 'Báo giá', 'I' => 30],
            7 => ['A' => 7, 'G' => 'Báo giá', 'H' => 1],
            8 => ['A' => 8, 'K' => 5],
        ];
        $layout = [
            'G' => 'response_type', 'H' => 'moq', 'I' => 'unit_price_before_tax', 'J' => 'tax_name',
            'K' => 'vat_rate', 'L' => 'lead_time_days', 'M' => 'origin', 'N' => 'manufacturer',
            'O' => 'specification', 'P' => 'remark', 'Q' => 'no_quote_reason',
        ];
        $result = QuotationTemplateService::parseRows($rows, array_fill_keys(range(2, 8), true), [], $layout);

        $this->assertSame([], $result['items']);
        $this->assertSame([
            ['row' => 2, 'code' => 'response_type'],
            ['row' => 3, 'code' => 'no_quote_reason'],
            ['row' => 4, 'code' => 'no_quote_amounts'],
            ['row' => 5, 'code' => 'quote_with_reason'],
            ['row' => 6, 'code' => 'moq'],
            ['row' => 7, 'code' => 'price'],
        ], $result['errors']);
    }

    public function test_decline_is_the_only_selection_and_blank_rows_stay_unanswered(): void
    {
        $layout = [
            'H' => 'decline', 'I' => 'no_quote_reason', 'J' => 'moq', 'K' => 'unit_price_before_tax',
            'N' => 'tax_name', 'O' => 'vat_rate', 'R' => 'lead_time_days', 'S' => 'origin',
            'T' => 'manufacturer', 'U' => 'specification', 'V' => 'remark',
        ];
        $result = QuotationTemplateService::parseRows([
            2 => ['A' => 2, 'J' => 2, 'K' => 30],
            3 => ['A' => 3, 'H' => 'Từ chối báo giá', 'I' => 'Hết hàng'],
            4 => ['A' => 4, 'I' => 'Hết hàng'],
            5 => ['A' => 5, 'H' => 'Từ chối báo giá'],
            6 => ['A' => 6, 'H' => 'Decline to quote', 'I' => 'Out of stock', 'K' => 15],
            7 => ['A' => 7, 'H' => 'Quote', 'J' => 2, 'K' => 30],
            8 => ['A' => 8, 'O' => 5],
            9 => ['A' => 9, 'J' => 2],
        ], array_fill_keys(range(2, 9), true), [], $layout);

        $this->assertSame(['quote', 'no_quote'], array_column($result['items'], 'response_type'));
        $this->assertSame([2, 3], array_column($result['items'], 'row'));
        $this->assertSame([
            ['row' => 4, 'code' => 'decline'],
            ['row' => 5, 'code' => 'no_quote_reason'],
            ['row' => 6, 'code' => 'no_quote_amounts'],
            ['row' => 7, 'code' => 'decline'],
            ['row' => 9, 'code' => 'price'],
        ], $result['errors']);
    }
}
