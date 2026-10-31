<?php

namespace App\Support;

/**
 * PR document kind on B30BizDoc (exactly one of PurHH / PurTT / PurNL is 1).
 */
enum PrDocumentType: string
{
    case Inquiry = 'hh';
    case Purchase = 'tt';
    case Exception = 'nl';

    public function bravoColumn(): string
    {
        return match ($this) {
            self::Inquiry => 'PurHH',
            self::Purchase => 'PurTT',
            self::Exception => 'PurNL',
        };
    }

    public function frontendPathConfigKey(): string
    {
        return match ($this) {
            self::Inquiry => 'pmsx_request_inquiry',
            self::Purchase => 'pmsx_purchase_request',
            self::Exception => 'pmsx_purchase_request_exception',
        };
    }

    public function defaultFrontendPath(): string
    {
        return match ($this) {
            self::Inquiry => '/pmsx/goods-requests/request-inquiry',
            self::Purchase => '/pmsx/goods-requests/purchase-request',
            self::Exception => '/pmsx/goods-requests/purchase-request-exception',
        };
    }

    public function authModuleConfigKey(): string
    {
        return match ($this) {
            self::Inquiry => 'MODULE_REQUEST_INQUIRY',
            self::Purchase => 'MODULE_REQUEST_PURCHASE',
            self::Exception => 'MODULE_REQUEST_PURCHASE_EXCEPTION',
        };
    }

    /** Localized label for mail copy (:source_label). */
    public function sourceLabel(string $locale = 'vi'): string
    {
        $loc = strtolower(trim($locale)) === 'en' ? 'en' : 'vi';

        return (string) __("mail.pr_document_types.{$this->value}", [], $loc);
    }

    public static function tryFromFlags(int $purHh, int $purTt, int $purNl): ?self
    {
        if ($purHh === 1) {
            return self::Inquiry;
        }
        if ($purTt === 1) {
            return self::Purchase;
        }
        if ($purNl === 1) {
            return self::Exception;
        }

        return null;
    }

    public static function tryFromRow(array $row): ?self
    {
        return self::tryFromFlags(
            (int) ($row['pur_hh'] ?? $row['PurHH'] ?? 0),
            (int) ($row['pur_tt'] ?? $row['PurTT'] ?? 0),
            (int) ($row['pur_nl'] ?? $row['PurNL'] ?? 0),
        );
    }
}
