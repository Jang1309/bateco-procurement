<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuotationTemplateService;
use PHPUnit\Framework\TestCase;

class QuotationTemplateParseTest extends TestCase
{
    private const RESPONDABLE = [5 => true, 6 => true, 7 => true];

    public function test_reads_quote_and_no_quote_rows_and_skips_blank_ones(): void
    {
        $result = QuotationTemplateService::parseRows([
            2 => ['A' => 5, 'G' => 2, 'H' => '1.200.000', 'I' => 10, 'J' => '7', 'K' => 'vn', 'L' => ' Horiba '],
            3 => ['A' => 6, 'O' => 'Hết hàng'],
            4 => ['A' => 7],
        ], self::RESPONDABLE);

        $this->assertSame([], $result['errors']);
        $this->assertSame([
            ['row' => 2, 'id' => 5, 'response_type' => 'quote', 'moq' => 2.0, 'unit_price_before_tax' => 1200000.0, 'vat_rate' => 10.0,
                'lead_time_days' => 7, 'origin' => 'VN', 'manufacturer' => 'Horiba', 'specification' => null, 'remark' => null],
            ['row' => 3, 'id' => 6, 'response_type' => 'no_quote', 'no_quote_reason' => 'Hết hàng'],
        ], $result['items']);
    }

    public function test_reads_number_formats(): void
    {
        $price = static fn (mixed $value) => QuotationTemplateService::parseRows([2 => ['A' => 5, 'G' => 1, 'H' => $value]], self::RESPONDABLE)['items'][0]['unit_price_before_tax'] ?? null;

        $this->assertSame(1200000.0, $price('1,200,000'));
        $this->assertSame(1200000.5, $price('1.200.000,5'));
        $this->assertSame(1200000.5, $price('1,200,000.5'));
        $this->assertSame(1.5, $price('1,5'));
        $this->assertSame(99.9, $price(99.9));
        $this->assertNull($price('abc'));
    }

    public function test_reports_bad_rows_by_excel_row_number(): void
    {
        $result = QuotationTemplateService::parseRows([
            2 => ['A' => 99, 'H' => 10, 'G' => 1],
            3 => ['A' => 5, 'H' => 10, 'G' => 1, 'O' => 'x'],
            4 => ['A' => 6, 'G' => 1],
            5 => ['A' => 7, 'H' => 10, 'G' => 1, 'I' => 120],
            6 => ['A' => 7, 'H' => 10, 'G' => 1],
        ], self::RESPONDABLE);

        $this->assertSame([
            ['row' => 2, 'code' => 'unknown_row'],
            ['row' => 3, 'code' => 'both'],
            ['row' => 4, 'code' => 'price'],
            ['row' => 5, 'code' => 'vat'],
            ['row' => 6, 'code' => 'unknown_row'],
        ], $result['errors']);
        $this->assertSame([], $result['items']);
    }
}
