<?php

namespace Tests\Unit\QuoteManagement;

use App\Rules\QuoteManagementRule;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Production lifecycle rules for RFQ / quotation / quotation item respond + soft-lock.
 */
class QuoteManagementRuleLifecycleTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_null_estimated_date_skips_line_deadline_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-07'));

        $this->assertTrue(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-15',
            null,
            'pending_response',
            'pending_response',
        ));

        $this->assertTrue(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-15',
            '',
            'pending_response',
            'pending_response',
        ));

        $this->assertFalse(QuoteManagementRule::isSupplierLineResponseLockedByEstimatedDate(null, 'pending_response'));
    }

    public function test_submit_allowed_on_exact_deadline_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10'));

        $this->assertFalse(QuoteManagementRule::isResponseDeadlinePassed('2026-09-10'));
        $this->assertTrue(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-15',
            '2026-09-10',
            'pending_response',
            'pending_response',
        ));
    }

    public function test_submit_blocked_after_line_deadline(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-11'));

        $this->assertTrue(QuoteManagementRule::isResponseDeadlinePassed('2026-09-10'));
        $this->assertFalse(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-15',
            '2026-09-10',
            'pending_response',
            'pending_response',
        ));
    }

    public function test_quotation_expired_blocks_even_when_rfq_open(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-12'));

        $this->assertFalse(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-10',
            null,
            'pending_response',
            'pending_response',
        ));

        $this->assertTrue(QuoteManagementRule::isSupplierResponseLocked(
            '2026-09-20',
            '2026-09-10',
            'pending_response',
        ));
    }

    public function test_rfq_expired_blocks_all_lines(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-21'));

        $this->assertFalse(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-25',
            null,
            'pending_response',
            'pending_response',
        ));
    }

    public function test_response_progress_unanswered_partial_full(): void
    {
        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_UNANSWERED,
            QuoteManagementRule::resolveResponseProgress(['pending_response', 'pending_response']),
        );

        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_PARTIAL,
            QuoteManagementRule::resolveResponseProgress(['responded', 'pending_response']),
        );

        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_FULL,
            QuoteManagementRule::resolveResponseProgress(['responded', 'no_quote']),
        );

        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_PARTIAL,
            QuoteManagementRule::resolveResponseProgress(['responded', 'cancelled', 'returned']),
        );
    }

    public function test_mixed_valid_and_expired_lines_detected_via_shared_rule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-12'));

        $canA = QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-20',
            null,
            'pending_response',
            'pending_response',
        );
        $canB = QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-20',
            '2026-09-10',
            'pending_response',
            'pending_response',
        );

        $this->assertTrue($canA);
        $this->assertFalse($canB);
        $this->assertFalse($canA && $canB);
    }

    public function test_extend_after_soft_lock_allowed_when_quotation_and_rfq_open(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-12'));

        $this->assertTrue(QuoteManagementRule::isSupplierLineResponseLockedByEstimatedDate(
            '2026-09-10',
            'pending_response',
        ));
        $this->assertFalse(QuoteManagementRule::isSupplierResponseLocked(
            '2026-09-20',
            '2026-09-20',
            'pending_response',
        ));

        $this->assertTrue(QuoteManagementRule::canRespondToLine(
            '2026-09-20',
            '2026-09-20',
            '2026-09-12',
            'pending_response',
            'pending_response',
        ));
    }

    public function test_estimated_date_cannot_exceed_quotation_expired(): void
    {
        $this->expectException(ValidationException::class);
        QuoteManagementRule::assertDateWithinInclusiveRange(
            '2026-09-25',
            '2026-09-01',
            '2026-09-20',
            'estimated_quotation_date',
        );
    }

    public function test_blocking_statuses_for_autocomplete_are_explicit(): void
    {
        $this->assertContains('draft', QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE);
        $this->assertContains('pending_response', QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE);
        $this->assertContains('returned', QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE);
        $this->assertNotContains('responded', QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE);
        $this->assertNotContains('pending_evaluation', QuoteManagementRule::BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE);

        $this->assertSame(
            QuoteManagementRule::BLOCKING_ITEM_STATUSES_FOR_COMPLETE,
            QuoteManagementRule::PENDING_ITEM_STATUSES_FOR_EXPIRY_CANCEL,
        );
    }

    public function test_rfq_expiry_with_partial_response_keeps_answered_progress(): void
    {
        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_PARTIAL,
            QuoteManagementRule::resolveResponseProgress([
                'responded',
                'pending_response',
                'cancelled',
            ]),
        );

        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_FULL,
            QuoteManagementRule::resolveResponseProgress([
                'responded',
                'cancelled',
            ]),
        );
    }

    public function test_buyer_blocked_when_quotation_expired_for_extend(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-12'));
        $this->expectException(ValidationException::class);
        QuoteManagementRule::assertQuotationNotExpiredForBuyerAction('2026-09-10');
    }

    public function test_no_quote_alone_is_not_full_valid_progress_for_business(): void
    {
        // Progress "full" với only no_quote vẫn có thể xảy ra ở rule layer;
        // service maybeMarkNoResponse / maybeAutoComplete phải phân biệt valid quote.
        $this->assertSame(
            QuoteManagementRule::LINE_RESPONSE_FULL,
            QuoteManagementRule::resolveResponseProgress(['no_quote', 'no_quote']),
        );
        $this->assertTrue(QuoteManagementRule::isAnsweredItemStatus('no_quote'));
        $this->assertTrue(QuoteManagementRule::isAnsweredItemStatus('responded'));
    }
}
