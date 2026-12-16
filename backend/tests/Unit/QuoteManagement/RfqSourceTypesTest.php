<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuotationRequestService;
use PHPUnit\Framework\TestCase;

class RfqSourceTypesTest extends TestCase
{
    public function test_lists_each_rfq_source_kind_and_code_once_in_a_fixed_order(): void
    {
        $docs = [
            'ROW-HH' => ['doc_no' => 'PR-HH ', 'pur_hh' => 1, 'pur_tt' => 0, 'pur_nl' => 0],
            'ROW-TT' => ['doc_no' => 'PR-TT', 'pur_hh' => 0, 'pur_tt' => 1, 'pur_nl' => 0],
            'ROW-NL' => ['doc_no' => 'PR-NL', 'pur_hh' => 0, 'pur_tt' => 0, 'pur_nl' => 1],
        ];

        $sources = QuotationRequestService::sourcesFromLines([
            ['request_id' => 1, 'row_id' => 'row-hh'],
            ['request_id' => 1, 'row_id' => 'ROW-HH'],
            ['request_id' => 2, 'row_id' => 'ROW-NL'],
            ['request_id' => 2, 'row_id' => 'ROW-TT'],
            ['request_id' => 3, 'row_id' => 'UNKNOWN'],
        ], $docs);

        $this->assertSame([
            1 => ['types' => ['hh'], 'codes' => ['PR-HH']],
            2 => ['types' => ['tt', 'nl'], 'codes' => ['PR-NL', 'PR-TT']],
        ], $sources);

        // Any of an RFQ's codes matches, in any letter case; LIKE wildcards are plain text.
        $this->assertSame([1], QuotationRequestService::requestIdsMatchingSourceCode($sources, 'pr-h'));
        $this->assertSame([2], QuotationRequestService::requestIdsMatchingSourceCode($sources, 'PR-TT'));
        $this->assertSame([1, 2], QuotationRequestService::requestIdsMatchingSourceCode($sources, 'PR'));
        $this->assertSame([], QuotationRequestService::requestIdsMatchingSourceCode($sources, 'PR%'));
    }
}
