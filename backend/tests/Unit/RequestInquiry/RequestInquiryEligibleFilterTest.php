<?php

namespace Tests\Unit\RequestInquiry;

use App\Repositories\RequestInquiryRepository;
use Tests\TestCase;

class RequestInquiryEligibleFilterTest extends TestCase
{
    public function test_repository_uses_rowversion_keyset_for_pr_only(): void
    {
        $ref = new \ReflectionClass(RequestInquiryRepository::class);
        $source = file_get_contents($ref->getFileName() ?: '');

        $this->assertNotFalse($source);
        $this->assertStringContainsString('DOC_CODE = \'PR\'', $source);
        $this->assertStringContainsString('DOC_STATUS_READY = 4', $source);
        $this->assertStringContainsString("where('DocCode', self::DOC_CODE)", $source);
        $this->assertStringContainsString("->orWhere('PurTT', 1)", $source);
        $this->assertStringContainsString("->orWhere('PurNL', 1)", $source);
        $this->assertStringContainsString("where('IsActive', 1)", $source);
        $this->assertStringContainsString('[timestamp] >', $source);
        $this->assertStringContainsString('[timestamp] <=', $source);
        $this->assertStringContainsString('orderByRaw(\'[timestamp] ASC\')', $source);
        $this->assertStringContainsString('SELECT CONVERT(varchar(16), @@DBTS, 2) AS rv', $source);
        $this->assertStringContainsString('Cache::forever', $source);
        $this->assertStringNotContainsString('offset(', strtolower((string) $source));
        $this->assertStringNotContainsString('SELECT *', $source);
        $this->assertStringNotContainsString('function listEligibleBizDocs', $source);
        $this->assertStringNotContainsString('RequestInquiryPendingWatch', $source);
        $this->assertStringContainsString('array_chunk($ids, $this->employeeLookupChunk())', $source);
    }
}
