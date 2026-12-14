<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\SupplierSuggestionService;
use PHPUnit\Framework\TestCase;

class SupplierSuggestionRankTest extends TestCase
{
    private const HISTORY = [
        ['supplier' => 1, 'doc' => 'A', 'date' => '2026-01-05', 'code' => 'OIL632', 'text' => 'Dầu Mobil SHC 632 thùng 20l', 'bought' => false],
        ['supplier' => 2, 'doc' => 'B', 'date' => '2026-02-01', 'code' => '', 'text' => 'Dầu Mobil SHC 632', 'bought' => false],
        ['supplier' => 2, 'doc' => 'C', 'date' => '2026-03-01', 'code' => '', 'text' => 'Dầu Mobil SHC 632 loại thùng', 'bought' => false],
        ['supplier' => 3, 'doc' => 'D', 'date' => '2026-03-02', 'code' => 'SALT', 'text' => 'Muối viên Visoft bao 10kg', 'bought' => false],
    ];

    public function test_matches_by_description_and_reports_history(): void
    {
        $ranked = SupplierSuggestionService::rank([['code' => '', 'text' => 'Dầu Mobil SHC 632, loại thùng']], self::HISTORY, '2026-03-10');

        $this->assertSame([2, 1], array_keys($ranked));
        $this->assertSame(['match' => 'similar', 'count' => 2, 'bought' => 0, 'lines' => 1, 'last_date' => '2026-03-01'], $ranked[2]);
    }

    public function test_same_item_code_ranks_first(): void
    {
        $ranked = SupplierSuggestionService::rank([['code' => 'OIL632', 'text' => 'Dầu Mobil SHC 632, loại thùng']], self::HISTORY);

        $this->assertSame(1, array_key_first($ranked));
        $this->assertSame('code', $ranked[1]['match']);
    }

    public function test_counts_how_many_lines_each_supplier_matches(): void
    {
        $ranked = SupplierSuggestionService::rank([
            ['code' => '', 'text' => 'Dầu Mobil SHC 632'],
            ['code' => '', 'text' => 'Dầu Mobil SHC 632 loại thùng', 'bought' => false],
            ['code' => 'SALT', 'text' => 'Muối viên Visoft'],
        ], self::HISTORY);

        $this->assertSame(2, $ranked[2]['lines']);
        $this->assertSame(1, $ranked[3]['lines']);
    }

    public function test_supplier_we_bought_from_beats_one_only_asked(): void
    {
        $history = [
            ['supplier' => 1, 'doc' => 'A', 'date' => '2026-03-01', 'code' => '', 'text' => 'Muối viên Visoft', 'bought' => false],
            ['supplier' => 2, 'doc' => 'P', 'date' => '2026-03-01', 'code' => '', 'text' => 'Muối viên Visoft', 'bought' => true],
        ];

        $ranked = SupplierSuggestionService::rank([['code' => '', 'text' => 'Muối viên Visoft']], $history, '2026-03-10');

        $this->assertSame([2, 1], array_keys($ranked));
        $this->assertSame(['count' => 0, 'bought' => 1], array_intersect_key($ranked[2], ['count' => 0, 'bought' => 0]));
    }

    public function test_recent_history_beats_old(): void
    {
        $history = [
            ['supplier' => 1, 'doc' => 'A', 'date' => '2024-03-01', 'code' => '', 'text' => 'Muối viên Visoft', 'bought' => false],
            ['supplier' => 2, 'doc' => 'B', 'date' => '2026-03-01', 'code' => '', 'text' => 'Muối viên Visoft', 'bought' => false],
        ];

        $ranked = SupplierSuggestionService::rank([['code' => '', 'text' => 'Muối viên Visoft']], $history, '2026-03-10');

        $this->assertSame([2, 1], array_keys($ranked));
    }

    public function test_unrelated_or_empty_lines_suggest_nothing(): void
    {
        $this->assertSame([], SupplierSuggestionService::rank([['code' => '', 'text' => 'Máy đo pH cầm tay']], self::HISTORY));
        $this->assertSame([], SupplierSuggestionService::rank([['code' => '', 'text' => '']], self::HISTORY));
        $this->assertSame([], SupplierSuggestionService::rank([['code' => '', 'text' => 'Dầu']], []));
    }
}
