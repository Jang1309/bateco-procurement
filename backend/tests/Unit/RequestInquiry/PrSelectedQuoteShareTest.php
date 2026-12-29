<?php

namespace Tests\Unit\RequestInquiry;

use App\Services\PrDocumentService;
use PHPUnit\Framework\TestCase;

class PrSelectedQuoteShareTest extends TestCase
{
    public function test_splits_a_merged_quote_line_by_quantity(): void
    {
        $quantities = ['A' => 30.0, 'B' => 10.0];

        $this->assertSame(1.0, PrDocumentService::quantityShare('A', ['A'], []));
        $this->assertSame(0.75, PrDocumentService::quantityShare('A', ['A', 'B'], $quantities));
        $this->assertSame(0.25, PrDocumentService::quantityShare('B', ['A', 'B'], $quantities));
        $this->assertSame(0.5, PrDocumentService::quantityShare('A', ['A', 'B'], []));
    }
}
