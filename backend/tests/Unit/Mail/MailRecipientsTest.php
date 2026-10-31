<?php

namespace Tests\Unit\Mail;

use App\Support\MailRecipients;
use PHPUnit\Framework\TestCase;

class MailRecipientsTest extends TestCase
{
    public function test_single_string_to_is_kept(): void
    {
        $result = MailRecipients::normalize('a@company.com');

        $this->assertSame(['a@company.com'], $result['to']);
        $this->assertSame([], $result['cc']);
    }

    public function test_multiple_to_are_kept(): void
    {
        $result = MailRecipients::normalize(['a@company.com', 'b@company.com']);

        $this->assertSame(['a@company.com', 'b@company.com'], $result['to']);
    }

    public function test_duplicate_to_is_removed_case_insensitive(): void
    {
        $result = MailRecipients::normalize(['a@company.com', 'A@company.com']);

        $this->assertSame(['a@company.com'], $result['to']);
    }

    public function test_invalid_and_empty_emails_are_dropped(): void
    {
        $result = MailRecipients::normalize(['', 'not-an-email', 'a@company.com', '  '], ['bad', '']);

        $this->assertSame(['a@company.com'], $result['to']);
        $this->assertSame([], $result['cc']);
    }

    public function test_cc_duplicates_and_to_overlap_are_removed(): void
    {
        $result = MailRecipients::normalize(
            ['a@company.com', 'b@company.com'],
            ['A@company.com', 'c@company.com', 'c@company.com'],
        );

        $this->assertSame(['a@company.com', 'b@company.com'], $result['to']);
        $this->assertSame(['c@company.com'], $result['cc']);
    }

    public function test_empty_cc_stays_empty(): void
    {
        $result = MailRecipients::normalize('a@company.com', []);

        $this->assertSame([], $result['cc']);
    }
}
