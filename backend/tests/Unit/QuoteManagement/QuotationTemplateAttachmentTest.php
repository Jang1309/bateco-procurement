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
        $quotations->shouldReceive('listQuotationItemsForReply')->with(31, 42, ['page' => 1, 'per_page' => 200])->times(9)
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
        $lookups->shouldReceive('taxes')->with('en')->once()->andReturn([
            ['code' => 'VAT10', 'name' => 'VAT 10%', 'rate' => 0.10],
            ['code' => 'VAT10F', 'name' => 'VAT 10% with fees', 'rate' => 10.0],
            ['code' => 'VAT0', 'name' => 'VAT 0%', 'rate' => 0.0],
            ['code' => 'N05', 'name' => 'Thuế GTGT hàng nhập khẩu 5%', 'rate' => 0.05],
        ]);
        $lookups->shouldReceive('taxes')->with('vi')->times(7)->andReturn([
            ['code' => 'VAT10', 'name' => 'Thuế GTGT 10%', 'rate' => 0.10],
            ['code' => 'VAT10F', 'name' => 'Thuế GTGT 10% (có phụ phí)', 'rate' => 10.0],
        ]);
        $this->assertSame('Việt Nam', $lookups->originName('vn', 'vi'));
        $this->assertNull($lookups->originName('ZZ', 'vi'));
        $templates = new QuotationTemplateService($quotations, Mockery::mock(QuotationRequestService::class), $lookups);
        $this->app->instance(QuotationTemplateService::class, $templates);
        DB::shouldReceive('connection->table->join->where->value')->once()->andReturn('RFQ-31');

        $queued = unserialize(serialize(new QuotationSentToSupplierNotification(
            'RFQ-31', 'QR-31', 'en', 'https://example.test/quotations', 'Buyer', 31, 42,
        )));
        $message = $queued->toMail(Notification::route('mail', 'supplier@example.test'));
        [$attachment] = $message->rawAttachments;
        $this->assertSame('Bao_gia_RFQ-31.xlsx', $attachment['name']);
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
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame(['RFQ-31', 'QR-31', 'Buyer'], [$sheet->getCell('C5')->getValue(), $sheet->getCell('G5')->getValue(), $sheet->getCell('C7')->getValue()]);
            $this->assertSame([['Valve'], ['Pump'], ['Filter'], [null]], $sheet->rangeToArray('B11:B14'));
            $this->assertInputProtection(
                $sheet,
                ['G11', 'H11', 'I11', 'J11', 'M11', 'Q11', 'R11', 'S11', 'T11', 'U11', 'G13', 'M13', 'S13'],
                ['A1', 'A11', 'B11', 'F11', 'G10', 'K11', 'L11', 'N11', 'O11', 'P11', 'V11', 'W11', 'AD1', 'AF1', 'AG1', 'AH1'],
            );
            $this->assertSame(1, $book->getSheetCount());
            foreach (['A', 'AD', 'AE', 'AF', 'AG', 'AH'] as $column) {
                $this->assertFalse($sheet->getColumnDimension($column)->getVisible());
            }

            $lastCountry = $sheet->getHighestDataRow('AF');
            foreach (['G11:G13' => '$AG$1:$AG$1', 'M11:M13' => '$AD$1:$AD$4', 'S11:S13' => '$AF$1:$AF$'.$lastCountry] as $range => $source) {
                $validation = $sheet->getDataValidationCollection()[$range];
                $this->assertSame(DataValidation::TYPE_LIST, $validation->getType());
                $this->assertSame($source, $validation->getFormula1());
                $this->assertTrue($validation->getShowDropDown());
                $this->assertTrue($validation->getAllowBlank());
                $this->assertTrue($validation->getShowErrorMessage());
                $this->assertSame(DataValidation::STYLE_STOP, $validation->getErrorStyle());
            }

            $this->assertSame([['Decline to quote']], $sheet->rangeToArray('AG1:AG1'));
            $this->assertNotEmpty($sheet->getConditionalStyles('I11:U13'));
            $this->assertNotEmpty($sheet->getConditionalStyles('H11:H13'));
            $this->assertSame([
                ['VAT 10% [VAT10]', 10.0],
                ['VAT 10% with fees [VAT10F]', 10.0],
                ['VAT 0% [VAT0]', 0.0],
                ['Thuế GTGT hàng nhập khẩu 5% [N05]', 5.0],
            ], $sheet->rangeToArray('AD1:AE4', null, false, false));
            $countries = array_column($sheet->rangeToArray('AF1:AF'.$lastCountry), 0);
            $this->assertContains('JP - Japan', $countries);
            $this->assertContains('VN - Vietnam', $countries);

            $this->assertSame('Include certificate', $sheet->getCell('F11')->getValue());
            $this->assertSame([
                'Item name', 'Requested Bateco specification', 'Unit', 'Requested Bateco quantity', 'Bateco remark',
                'Decline (if applicable)', 'No-quote reason', 'Quantity', 'Unit price (USD)', 'Amount (USD)', 'Amount (VND)',
                'VAT (Name)', 'VAT (%)', 'Tax amount (USD)', 'Tax amount (VND)', 'Specification', 'Manufacturer',
                'Country of origin', 'Lead time (days)', 'Remark',
            ], array_values(array_filter($sheet->rangeToArray('B10:AC10')[0])));
            $this->assertNull($sheet->getCell('V11')->getValue());
            $this->assertNull($sheet->getCell('W11')->getValue());
            $this->assertEquals(25000, $sheet->getCell('AH1')->getValue());
            $this->assertStringContainsString('"USD"', $sheet->getStyle('K11')->getNumberFormat()->getFormatCode());
            $this->assertStringContainsString('"VND"', $sheet->getStyle('L11')->getNumberFormat()->getFormatCode());

            $this->assertNull($sheet->getCell('G11')->getValue());
            $sheet->setCellValue('I11', 2)->setCellValue('J11', 200);
            $this->assertEquals(0, $sheet->getCell('O11')->getCalculatedValue());
            $sheet->setCellValue('M11', $sheet->getCell('AD4')->getValue());
            $book->getCalculationEngine()->clearCalculationCache();
            foreach (['K11' => 400, 'L11' => 10000000, 'N11' => 5, 'O11' => 20, 'P11' => 500000] as $cell => $amount) {
                $this->assertEquals($amount, $sheet->getCell($cell)->getCalculatedValue(), $cell);
            }
            $sheet->setCellValue('M11', $sheet->getCell('AD2')->getValue());
            $sheet->setCellValue('S11', 'VN - Vietnam');
            // Display values must never affect the response read from the file.
            $sheet->setCellValue('N11', 99)->setCellValue('L11', 999);
            $sheet->setCellValue('G12', 'Decline to quote')->setCellValue('H12', 'Out of stock');
            $this->assertSame('', $sheet->getCell('K12')->getCalculatedValue());
            $this->assertSame('', $sheet->getCell('P12')->getCalculatedValue());
            $sheet->setCellValue('I13', 1)->setCellValue('J13', 200)->setCellValue('M13', 'Inactive tax [OLD]');
            IOFactory::createWriter($book, 'Xlsx')->save($path);

            app()->setLocale('vi');
            $fileForUpload = new \Illuminate\Http\UploadedFile($path, $attachment['name'], test: true);
            $result = $templates->read($fileForUpload, 31, 42);
            $this->assertSame([__('api.quote_template.row_error', ['row' => 13, 'message' => __('api.quote_template.error_tax_name')])], $result['errors']);
            $this->assertSame(2.0, $result['items'][0]['moq']);
            $this->assertSame(200.0, $result['items'][0]['unit_price_before_tax']);
            $this->assertSame(10.0, $result['items'][0]['vat_rate']);
            $this->assertArrayNotHasKey('status', $result['items'][0]);
            $this->assertArrayNotHasKey('currency', $result['items'][0]);
            $this->assertSame('VAT10F', $result['items'][0]['tax_code']);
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
                if (! str_contains($layout, 'tax_name')) {
                    $this->assertSame(7.0, $previous['items'][0]['vat_rate']);
                    $this->assertArrayNotHasKey('tax_code', $previous['items'][0]);
                } else {
                    // Same answers; only the Excel row numbers differ from the branded layout.
                    $withoutRow = static fn (array $items): array => array_map(static fn (array $item): array => array_diff_key($item, ['row' => 0]), $items);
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
        $quoted = ['response_type' => 'Quote', 'moq' => 2, 'unit_price_before_tax' => 200, 'tax_name' => 'VAT 10% with fees [VAT10F]', 'vat_rate' => 7, 'origin' => 'VN'];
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
                ['G11', 'H11', 'I11', 'J11', 'L11', 'O11', 'P11', 'Q11', 'R11', 'S11'],
                ['A11', 'B11', 'F11', 'G10', 'K11', 'M11', 'N11', 'T11', 'U11', 'AG1'],
            );
            $headers = $sheet->rangeToArray('B10:AC10')[0];
            $this->assertSame([
                'Tên hàng', 'Thông số kỹ thuật Bateco yêu cầu', 'ĐVT', 'Số lượng Bateco yêu cầu', 'Ghi chú Bateco',
                'Từ chối (nếu có)', 'Lý do không báo giá', 'Số lượng', 'Đơn giá VND', 'Thành tiền VND',
                'VAT (Tên)', 'VAT (%)', 'Tiền thuế VND', 'Thông số kỹ thuật', 'Hãng sản xuất',
                'Xuất xứ', 'Thời gian giao (ngày)', 'Ghi chú',
            ], array_values(array_filter($headers)));
            $this->assertNull($sheet->getCell('AH1')->getValue());
            $sheet->setCellValue('I11', 2)->setCellValue('J11', 100000);
            $this->assertEquals(200000, $sheet->getCell('K11')->getCalculatedValue());
            $this->assertEquals(0, $sheet->getCell('N11')->getCalculatedValue());
            IOFactory::createWriter($book, 'Xlsx')->save($path);

            $result = $templates->read(new \Illuminate\Http\UploadedFile($path, $attachment['name'], test: true), 31, 42);
            $this->assertSame([], $result['errors']);
            $this->assertSame(100000.0, $result['items'][0]['unit_price_before_tax']);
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
