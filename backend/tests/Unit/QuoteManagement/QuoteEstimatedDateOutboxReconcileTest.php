<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuoteDeadlineMailService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class QuoteEstimatedDateOutboxReconcileTest extends TestCase
{
    private function service(): QuoteDeadlineMailService
    {
        return (new ReflectionClass(QuoteDeadlineMailService::class))->newInstanceWithoutConstructor();
    }

    public function test_reconcile_outcome_matches_expected_bravo_value(): void
    {
        $audit = $this->service();

        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_SYNCED,
            $audit->resolveEstimatedDateReconcileOutcome('2026-09-15', '2026-09-15'),
        );
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_SYNCED,
            $audit->resolveEstimatedDateReconcileOutcome(null, null),
        );
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_SYNCED,
            $audit->resolveEstimatedDateReconcileOutcome('', null),
        );
    }

    public function test_reconcile_outcome_conflict_when_bravo_changed_again(): void
    {
        $audit = $this->service();

        // Bravo success → local fail → Bravo later changed to another date before reconcile.
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_CONFLICT,
            $audit->resolveEstimatedDateReconcileOutcome('2026-09-15', '2026-10-01'),
        );
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_CONFLICT,
            $audit->resolveEstimatedDateReconcileOutcome('2026-09-15', null),
        );
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_CONFLICT,
            $audit->resolveEstimatedDateReconcileOutcome(null, '2026-09-15'),
        );
    }

    public function test_self_test_bravo_success_local_fail_then_bravo_changed_marks_conflict_path(): void
    {
        $audit = $this->service();

        // Simulate outbox expected value after Bravo write succeeded.
        $expectedFromOutbox = '2026-09-20';
        // Later another update changed Bravo before reconcile ran.
        $bravoNow = '2026-09-25';

        $outcome = $audit->resolveEstimatedDateReconcileOutcome($expectedFromOutbox, $bravoNow);
        $this->assertSame(QuoteDeadlineMailService::BRAVO_SYNC_CONFLICT, $outcome);

        // Matching re-read would allow audit completion.
        $this->assertSame(
            QuoteDeadlineMailService::BRAVO_SYNC_SYNCED,
            $audit->resolveEstimatedDateReconcileOutcome($expectedFromOutbox, $expectedFromOutbox),
        );
    }
}
