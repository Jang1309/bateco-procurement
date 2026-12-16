<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuotationRequestService;
use PHPUnit\Framework\TestCase;

class RfqSourceTypesTest extends TestCase
{
    public function test_lists_each_rfq_source_kind_once_in_a_fixed_order(): void
    {
        $flags = [
            'ROW-HH' => ['pur_hh' => 1, 'pur_tt' => 0, 'pur_nl' => 0],
            'ROW-TT' => ['pur_hh' => 0, 'pur_tt' => 1, 'pur_nl' => 0],
            'ROW-NL' => ['pur_hh' => 0, 'pur_tt' => 0, 'pur_nl' => 1],
        ];

        $types = QuotationRequestService::sourceTypesFromLines([
            ['request_id' => 1, 'row_id' => 'row-hh'],
            ['request_id' => 1, 'row_id' => 'ROW-HH'],
            ['request_id' => 2, 'row_id' => 'ROW-NL'],
            ['request_id' => 2, 'row_id' => 'ROW-TT'],
            ['request_id' => 3, 'row_id' => 'UNKNOWN'],
        ], $flags);

        $this->assertSame([1 => ['hh'], 2 => ['tt', 'nl']], $types);
    }
}
