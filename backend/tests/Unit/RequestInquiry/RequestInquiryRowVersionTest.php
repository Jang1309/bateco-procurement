<?php

namespace Tests\Unit\RequestInquiry;

use App\Repositories\RequestInquiryRepository;
use PHPUnit\Framework\TestCase;

class RequestInquiryRowVersionTest extends TestCase
{
    public function test_normalize_pads_and_strips_non_hex(): void
    {
        $this->assertSame('000000000000000A', RequestInquiryRepository::normalizeHex('A'));
        $this->assertSame('00000000000000FF', RequestInquiryRepository::normalizeHex('0xFF'));
        $this->assertSame('0000000000000000', RequestInquiryRepository::normalizeHex(''));
    }

    public function test_compare_orders_rowversions(): void
    {
        $this->assertSame(-1, RequestInquiryRepository::compareRowVersion('A', 'B'));
        $this->assertSame(0, RequestInquiryRepository::compareRowVersion('000A', 'A'));
        $this->assertSame(1, RequestInquiryRepository::compareRowVersion('10', '0F'));
    }

    public function test_sql_binary_literal_is_hex_only(): void
    {
        $this->assertSame('0x00000000000000FF', RequestInquiryRepository::sqlBinaryLiteral('0xFF'));
        $this->assertMatchesRegularExpression(
            '/^0x[0-9A-F]{16}$/',
            RequestInquiryRepository::sqlBinaryLiteral('0xFF;DROP TABLE'),
        );
    }
}
