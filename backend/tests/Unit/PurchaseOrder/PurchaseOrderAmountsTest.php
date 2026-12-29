<?php

namespace Tests\Unit\PurchaseOrder;

use App\Services\PurchaseOrderService;
use PHPUnit\Framework\TestCase;

class PurchaseOrderAmountsTest extends TestCase
{
    public function test_vat_is_added_on_top_of_the_price(): void
    {
        $a = PurchaseOrderService::lineAmounts(3, 1111.5, 0.08, false, 0, 1);

        $this->assertSame([3335.0, 3335.0, 267.0], [$a['OriginalAmount9'], $a['OriginalAmount'], $a['OriginalAmount3']]);
        $this->assertSame([3335.0, 3335.0, 267.0], [$a['Amount9'], $a['Amount'], $a['Amount3']]);
    }

    public function test_vat_is_split_out_when_the_price_includes_it(): void
    {
        $a = PurchaseOrderService::lineAmounts(2, 540000, 0.08, true, 0, 1);

        $this->assertSame([1080000.0, 1000000.0, 80000.0], [$a['OriginalAmount9'], $a['OriginalAmount'], $a['OriginalAmount3']]);
    }

    public function test_foreign_currency_keeps_cents_and_rounds_the_vnd_side(): void
    {
        $a = PurchaseOrderService::lineAmounts(3, 18.555, 0.1, false, 2, 26350.5);

        $this->assertSame([55.67, 5.57], [$a['OriginalAmount'], $a['OriginalAmount3']]);
        $this->assertSame([1466932.0, 146772.0], [$a['Amount'], $a['Amount3']]);
        $this->assertSame(488933.5275, $a['UnitCost']);
    }

    public function test_an_exact_half_rounds_up_despite_float_noise(): void
    {
        $this->assertSame(2237310391.64, PurchaseOrderService::lineAmounts(104445, 21420.943, 0, false, 2, 1)['OriginalAmount']);
    }
}
