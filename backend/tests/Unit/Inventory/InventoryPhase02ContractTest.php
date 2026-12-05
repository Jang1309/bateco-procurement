<?php

namespace Tests\Unit\Inventory;

use PHPUnit\Framework\TestCase;

class InventoryPhase02ContractTest extends TestCase
{
    public function test_auth_catalog_registers_inventory_modules_without_auto_grant(): void
    {
        $auth = file_get_contents(dirname(__DIR__, 3).'/config/auth.php');
        $seeder = file_get_contents(dirname(__DIR__, 3).'/database/seeders/AuthorizationSeeder.php');
        $lookup = file_get_contents(dirname(__DIR__, 3).'/database/seeders/InventoryLookupSeeder.php');
        $migration = file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_04_160000_create_inventory_tables.php');

        foreach ([
            'INVENTORY_DASHBOARD',
            'INVENTORY_SESSION',
            'INVENTORY_REPORT',
            'INVENTORY_CATALOG',
            'VIEW_BOOK_QUANTITY',
            'UPDATE_BOOK_QUANTITY',
            'IMPORT_BOOK_QUANTITY',
            'EXPORT_BOOK_QUANTITY',
            'MANAGE_MEMBERS',
            'FN_COUNT',
        ] as $code) {
            $this->assertStringContainsString($code, $auth);
        }

        $this->assertStringContainsString('MODULE_INVENTORY_SESSION', $seeder);
        $this->assertStringContainsString('MODULE_INVENTORY_CATALOG', $seeder);
        $this->assertStringNotContainsString("Schema::create('users'", $migration);
        $this->assertStringContainsString("CONNECTION = 'procurement'", $migration);
        $this->assertStringContainsString('assertColumns', $migration);
        $this->assertStringContainsString('firstOrCreate', $lookup);
        $this->assertStringContainsString('Cách ly, chờ đánh giá', $lookup);
        $this->assertStringContainsString('Cách ly chờ đánh giá', $lookup);
        $this->assertStringNotContainsString('inventory_items', $migration);
    }

    public function test_inventory_modules_are_excluded_for_full_access_users_too(): void
    {
        $seeder = file_get_contents(dirname(__DIR__, 3).'/database/seeders/AuthorizationSeeder.php');
        $grant = $this->methodSlice($seeder, 'seedInternalUserAccess');

        $this->assertStringContainsString('MODULE_INVENTORY_DASHBOARD', $grant);
        $this->assertStringContainsString('if (! $fullAccess)', $grant);
        $this->assertStringContainsString('MODULE_ACCESS_CONTROL', $grant);
    }

    private function methodSlice(string $source, string $method): string
    {
        $start = strpos($source, 'function '.$method);
        $this->assertNotFalse($start);
        $next = strpos($source, 'private function', $start + 10);

        return $next === false ? substr($source, $start) : substr($source, $start, $next - $start);
    }
}
