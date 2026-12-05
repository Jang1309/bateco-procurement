<?php

namespace Tests\Unit\Inventory;

use App\Services\Inventory\InventoryChemicalCalculationService;
use PHPUnit\Framework\TestCase;

class InventoryChemicalCalculationServiceTest extends TestCase
{
    private InventoryChemicalCalculationService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new InventoryChemicalCalculationService;
    }

    public function test_example_quantities_sum_packages_and_weight(): void
    {
        $result = $this->calculator->calculate([
            'item_name' => 'Dung môi',
            'full_package_quantity' => 10,
            'partial_package_quantity' => 2,
            'net_weight_per_unit' => 24,
            'partial_net_weight' => 15,
            'expiry_date' => '2026-12-31',
            'counting_date' => '2026-12-09',
        ]);

        $this->assertSame('12', $result['total_quantity']);
        $this->assertSame('255', $result['total_net_weight']);
        $this->assertSame(22, $result['remaining_days']);
        $this->assertSame('CẢNH BÁO KHẨN', $result['expiry_status']);
    }

    public function test_missing_partial_quantity_stays_null_and_zero_is_a_number(): void
    {
        $missing = $this->calculator->calculate([
            'item_name' => 'Axit',
            'full_package_quantity' => 10,
            'partial_package_quantity' => null,
            'net_weight_per_unit' => 24,
            'partial_net_weight' => 15,
        ]);
        $zero = $this->calculator->calculate([
            'item_name' => 'Axit',
            'full_package_quantity' => 10,
            'partial_package_quantity' => 0,
            'net_weight_per_unit' => 24,
            'partial_net_weight' => 0,
        ]);

        $this->assertNull($missing['total_quantity']);
        $this->assertNull($missing['total_net_weight']);
        $this->assertSame('10', $zero['total_quantity']);
        $this->assertSame('240', $zero['total_net_weight']);
    }

    public function test_expiry_boundaries_use_counting_date(): void
    {
        $this->assertSame('HẾT HẠN', $this->expiryLabel('2026-01-01', '2025-12-31'));
        $this->assertSame('CẢNH BÁO KHẨN', $this->expiryLabel('2026-01-01', '2026-01-01'));
        $this->assertSame('CẢNH BÁO KHẨN', $this->expiryLabel('2026-01-01', '2026-01-31'));
        $this->assertSame('SẮP HẾT HẠN', $this->expiryLabel('2026-01-01', '2026-02-01'));
        $this->assertSame('SẮP HẾT HẠN', $this->expiryLabel('2026-01-01', '2026-04-01'));
        $this->assertSame('CẦN THEO DÕI', $this->expiryLabel('2026-01-01', '2026-04-02'));
        $this->assertSame('CẦN THEO DÕI', $this->expiryLabel('2026-01-01', '2026-06-30'));
        $this->assertSame('CÒN HẠN', $this->expiryLabel('2026-01-01', '2026-07-01'));
    }

    public function test_expiry_status_follows_excel_null_rules(): void
    {
        $this->assertNull($this->calculator->calculate([
            'item_name' => '   ',
            'expiry_date' => '2026-12-31',
            'counting_date' => '2026-12-01',
        ])['expiry_status']);

        $this->assertSame('CHƯA XÁC ĐỊNH', $this->calculator->calculate([
            'item_name' => 'Hàng',
            'expiry_date' => null,
            'counting_date' => '2026-12-01',
        ])['expiry_status']);

        $named = $this->calculator->calculate([
            'item_name' => 'Hàng',
            'expiry_date' => '2026-12-31',
            'counting_date' => null,
        ]);
        $this->assertNull($named['remaining_days']);
        $this->assertNull($named['expiry_status']);
    }

    private function expiryLabel(string $counting, string $expiry): ?string
    {
        return $this->calculator->calculate([
            'item_name' => 'Hàng',
            'expiry_date' => $expiry,
            'counting_date' => $counting,
        ])['expiry_status'];
    }
}
