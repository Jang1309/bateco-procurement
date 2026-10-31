<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuoteDeadlineMailService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class QuoteDeadlineMailStaleReclaimTest extends TestCase
{
    private function service(): QuoteDeadlineMailService
    {
        return (new ReflectionClass(QuoteDeadlineMailService::class))->newInstanceWithoutConstructor();
    }

    public function test_stale_claimed_and_queued_are_reclaimable_sent_is_not(): void
    {
        $audit = $this->service();

        $freshClaimed = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_CLAIMED,
            'claimed_at' => now()->toDateTimeString(),
            'queued_at' => null,
        ];
        $this->assertFalse($audit->isStaleClaimOrQueued($freshClaimed));

        $staleClaimed = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_CLAIMED,
            'claimed_at' => now()->subSeconds(QuoteDeadlineMailService::mailStaleSeconds() + 5)->toDateTimeString(),
            'queued_at' => null,
        ];
        $this->assertTrue($audit->isStaleClaimOrQueued($staleClaimed));

        $staleQueued = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_QUEUED,
            'claimed_at' => now()->subHour()->toDateTimeString(),
            'queued_at' => now()->subSeconds(QuoteDeadlineMailService::mailStaleSeconds() + 5)->toDateTimeString(),
        ];
        $this->assertTrue($audit->isStaleClaimOrQueued($staleQueued));

        $sent = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_SENT,
            'claimed_at' => now()->subDay()->toDateTimeString(),
            'queued_at' => now()->subDay()->toDateTimeString(),
        ];
        $this->assertFalse($audit->isStaleClaimOrQueued($sent));
    }

    public function test_boundary_age_equal_stale_seconds_is_reclaimable_via_lte(): void
    {
        $audit = $this->service();
        $stale = QuoteDeadlineMailService::mailStaleSeconds();

        // Code uses Carbon::lte(now()->subSeconds(N)) → age >= N is stale.
        $exact = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_CLAIMED,
            'claimed_at' => now()->subSeconds($stale)->toDateTimeString(),
            'queued_at' => null,
        ];
        $this->assertTrue($audit->isStaleClaimOrQueued($exact));

        $justUnder = (object) [
            'status' => QuoteDeadlineMailService::MAIL_STATUS_CLAIMED,
            'claimed_at' => now()->subSeconds(max(1, $stale - 5))->toDateTimeString(),
            'queued_at' => null,
        ];
        $this->assertFalse($audit->isStaleClaimOrQueued($justUnder));
    }

    public function test_mail_stale_seconds_never_below_sixty(): void
    {
        $this->assertGreaterThanOrEqual(60, QuoteDeadlineMailService::mailStaleSeconds());
    }
}
