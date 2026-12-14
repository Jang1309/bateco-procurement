<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuotationRequestService;
use PHPUnit\Framework\TestCase;

class ItemSendStatusFilterTest extends TestCase
{
    public function test_each_line_matches_only_its_send_status(): void
    {
        $items = [
            ['id' => 1, 'status' => 'draft'],
            ['id' => 2, 'status' => 'draft'],
            ['id' => 3, 'status' => 'pending_response'],
            ['id' => 4, 'status' => 'cancelled'],
            ['id' => 5, 'status' => 'completed'],
        ];
        $ids = static fn (string $status): array => array_column(
            QuotationRequestService::filterItemsBySendStatus($items, $status, [2, 3, 4]),
            'id'
        );

        $this->assertSame([1, 5], $ids('unassigned'));
        $this->assertSame([2], $ids('assigned'));
        $this->assertSame([3], $ids('sent'));
    }
}
