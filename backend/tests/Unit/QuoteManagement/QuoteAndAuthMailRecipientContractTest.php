<?php

namespace Tests\Unit\QuoteManagement;

use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationReviewService;
use App\Services\QuoteManagement\QuotationService;
use App\Services\QuoteManagement\QuoteDeadlineMailService;
use PHPUnit\Framework\TestCase;

class QuoteAndAuthMailRecipientContractTest extends TestCase
{
    public function test_create_rfq_mails_pic_and_ccs_creator_when_different(): void
    {
        $source = $this->source(QuotationRequestService::class);

        $this->assertStringContainsString('if ((int) $assigneeId === $createdByUserId) {', $source);
        $this->assertStringContainsString('resolveCcExcludingToUser($createdByUserId, (int) $assigneeId)', $source);
        $this->assertStringContainsString('new QuotationAssignedNotification(', $source);
    }

    public function test_change_pic_mails_new_pic_and_ccs_creator_when_different(): void
    {
        $source = $this->source(QuotationRequestService::class);

        $this->assertStringContainsString('if ($newPic !== $actorUserId) {', $source);
        $this->assertStringContainsString('notifyInternalPicAssigned(', $source);
        $this->assertStringContainsString('resolveCcExcludingToUser($createdByUserId, $assigneeUserId)', $source);
    }

    public function test_supplier_respond_mails_pic_and_ccs_rfq_creator(): void
    {
        $source = $this->source(QuotationService::class);

        $this->assertStringContainsString('new QuotationRespondedInternalNotification(', $source);
        $this->assertStringContainsString('findMailContext($quotationId, withPersonInCharge: true)', $source);
        $this->assertStringContainsString("(\$ctx['created_by_user_id'] ?? 0)", $source);
        $this->assertStringContainsString('resolveCcExcludingToUser(', $source);
    }

    public function test_supplier_send_and_milestones_do_not_pass_cc(): void
    {
        $requestSource = $this->source(QuotationRequestService::class);
        $quotationSource = $this->source(QuotationService::class);

        $this->assertStringContainsString('new QuotationSentToSupplierNotification(', $requestSource);
        $this->assertStringContainsString("'quotation_sent_supplier_mail_failed'", $requestSource);
        $this->assertFalse(str_contains(
            $this->methodBody($requestSource, 'notifySupplierApproversOnSend'),
            'resolveCcExcludingToUser',
        ));
        $this->assertFalse(str_contains(
            $this->methodBody($requestSource, 'notifySupplierQuotationMilestone'),
            'resolveCcExcludingToUser',
        ));
        $this->assertFalse(str_contains(
            $this->methodBody($quotationSource, 'notifySupplierQuotationMilestone'),
            'resolveCcExcludingToUser',
        ));

        foreach ([
            'quotation_supplier_new_lines',
            'quotation_line_cancelled',
            'quotation_deadline_extended',
            'quotation_returned_to_quoter',
            'quotation_cancelled',
        ] as $mailKey) {
            $this->assertStringContainsString("'{$mailKey}'", $requestSource.$quotationSource);
        }
    }

    public function test_deadline_internal_mails_cc_creator_supplier_mails_do_not(): void
    {
        $source = $this->source(QuoteDeadlineMailService::class);

        $this->assertStringContainsString('resolveCcExcludingToUser($createdByUserId, $picUserId)', $source);
        $this->assertFalse(str_contains(
            $this->methodBody($source, 'notifySupplierUsersForQuotation'),
            'resolveCcExcludingToUser',
        ));
        foreach ([
            'quotation_deadline_reminder_t3',
            'quotation_deadline_reminder_t1',
            'quotation_deadline_reminder_t1_internal',
            'quotation_soft_lock',
            'quotation_line_soft_lock',
            'quotation_rfq_expired_supplier',
            'quotation_rfq_expired_internal',
            'quotation_rfq_auto_completed_internal',
        ] as $mailKey) {
            $this->assertStringContainsString("'{$mailKey}'", $source);
        }
    }

    public function test_review_events_keep_existing_notifications_without_cc_helper(): void
    {
        $source = $this->source(QuotationReviewService::class);

        $this->assertStringContainsString('new QuotationReviewSubmittedNotification(', $source);
        $this->assertStringContainsString('new QuotationReviewPendingLevel2Notification(', $source);
        $this->assertStringContainsString('new QuotationReviewApprovedNotification(', $source);
        $this->assertStringContainsString('new QuotationReviewRejectedNotification(', $source);
        $this->assertStringNotContainsString('resolveCcExcludingToUser', $source);
    }

    /**
     * @param  class-string  $class
     */
    private function source(string $class): string
    {
        $path = (new \ReflectionClass($class))->getFileName();
        $this->assertNotFalse($path);
        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function methodBody(string $source, string $method): string
    {
        $needle = 'function '.$method.'(';
        $start = strpos($source, $needle);
        $this->assertNotFalse($start, $method.' not found');
        $next = strpos($source, "\n    private function ", $start + strlen($needle));
        $end = $next === false ? strlen($source) : $next;

        return substr($source, $start, $end - $start);
    }
}
