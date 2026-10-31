<?php

namespace App\Rules;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

final class QuoteManagementRule
{
    public const AWAITING_RESPONSE_STATUSES = ['pending_response', 'returned'];

    public const LINE_RESPONSE_UNANSWERED = 'unanswered';

    public const LINE_RESPONSE_PARTIAL = 'partial';

    public const LINE_RESPONSE_FULL = 'full';

    public const ANSWERED_ITEM_STATUSES = ['responded', 'no_quote'];

    public const BLOCKING_QUOTATION_STATUSES_FOR_COMPLETE = [
        'draft',
        'pending_response',
        'returned',
    ];

    public const BLOCKING_ITEM_STATUSES_FOR_COMPLETE = [
        'draft',
        'pending_response',
        'returned',
    ];

    public const PENDING_ITEM_STATUSES_FOR_EXPIRY_CANCEL = [
        'draft',
        'pending_response',
        'returned',
    ];

    public static function normalizeDateString(string $value): string
    {
        return Carbon::parse(trim($value))->toDateString();
    }

    public static function assertExpiredNotBeforeRequestDate(
        string $expiredDate,
        ?string $requestDate,
        string $field = 'expired_date',
    ): void {
        $requestDate = trim((string) ($requestDate ?? ''));
        if ($requestDate === '') {
            return;
        }

        if (Carbon::parse($expiredDate)->startOfDay()->lt(Carbon::parse($requestDate)->startOfDay())) {
            throw ValidationException::withMessages([
                $field => [__('validation.fields.quotation_request.expired_before_request')],
            ]);
        }
    }

    /**
     * Ngày hiệu lực báo giá không được sau ngày hiệu lực RFQ (hướng A: RFQ là hạn cứng).
     */
    public static function assertExpiredNotAfterRfqExpired(
        string $expiredDate,
        ?string $rfqExpiredDate,
        string $field = 'expired_date',
    ): void {
        $rfqExpiredDate = trim((string) ($rfqExpiredDate ?? ''));
        if ($rfqExpiredDate === '') {
            return;
        }

        if (Carbon::parse($expiredDate)->startOfDay()->gt(Carbon::parse($rfqExpiredDate)->startOfDay())) {
            throw ValidationException::withMessages([
                $field => [__('validation.fields.quotation_request.expired_after_rfq')],
            ]);
        }
    }

    /**
     * Ngày phải nằm trong khoảng [minDate, maxDate] (inclusive), bỏ qua đầu mút trống.
     */
    public static function assertDateWithinInclusiveRange(
        string $date,
        ?string $minDate,
        ?string $maxDate,
        string $field,
    ): void {
        $day = Carbon::parse($date)->startOfDay();
        $minDate = trim((string) ($minDate ?? ''));
        $maxDate = trim((string) ($maxDate ?? ''));
        $minLabel = $minDate !== '' ? Carbon::parse($minDate)->format('d/m/Y') : '—';
        $maxLabel = $maxDate !== '' ? Carbon::parse($maxDate)->format('d/m/Y') : '—';
        $message = __('validation.fields.quotation_request.estimated_quotation_date_out_of_range', [
            'min' => $minLabel,
            'max' => $maxLabel,
        ]);

        if ($minDate !== '' && $day->lt(Carbon::parse($minDate)->startOfDay())) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }

        if ($maxDate !== '' && $day->gt(Carbon::parse($maxDate)->startOfDay())) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }
    }

    public static function assertExpiredNotBeforeToday(string $expiredDate, string $field = 'expired_date'): void
    {
        if (self::isResponseDeadlinePassed($expiredDate)) {
            throw ValidationException::withMessages([
                $field => [__('validation.fields.quotation_request.expired_in_past')],
            ]);
        }
    }

    public static function isResponseDeadlinePassed(?string $expiredDate): bool
    {
        $expiredDate = trim((string) ($expiredDate ?? ''));
        if ($expiredDate === '') {
            return false;
        }

        return Carbon::parse($expiredDate)->startOfDay()->lt(Carbon::today());
    }

    public static function isAwaitingResponseStatus(?string $status): bool
    {
        return in_array(trim((string) ($status ?? '')), self::AWAITING_RESPONSE_STATUSES, true);
    }

    public static function isAnsweredItemStatus(?string $status): bool
    {
        return in_array(trim((string) ($status ?? '')), self::ANSWERED_ITEM_STATUSES, true);
    }

    /**
     * Khóa header phiếu: RFQ hoặc quotation.expired_date đã qua.
     */
    public static function isSupplierResponseLocked(
        ?string $rfqExpiredDate,
        ?string $quotationExpiredDate,
        ?string $status,
    ): bool {
        if (! self::isAwaitingResponseStatus($status)) {
            return false;
        }

        return self::isResponseDeadlinePassed($rfqExpiredDate)
            || self::isResponseDeadlinePassed($quotationExpiredDate);
    }

    /**
     * Soft-lock theo dòng: EstimatedQuotationDate đã qua.
     * null/rỗng → bỏ qua hạn riêng dòng (vẫn chịu hạn RFQ/quotation ở canRespondToLine).
     */
    public static function isSupplierLineResponseLockedByEstimatedDate(
        ?string $estimatedQuotationDate,
        ?string $itemStatus = null,
    ): bool {
        if ($itemStatus !== null && $itemStatus !== '' && ! self::isAwaitingResponseStatus($itemStatus)) {
            return false;
        }

        $estimatedQuotationDate = trim((string) ($estimatedQuotationDate ?? ''));
        if ($estimatedQuotationDate === '') {
            return false;
        }

        return self::isResponseDeadlinePassed($estimatedQuotationDate);
    }

    /**
     * Rule dùng chung: NCC được phản hồi dòng này hay không.
     * NULL EstimatedQuotationDate chỉ bỏ qua hạn dòng; vẫn khóa nếu RFQ/quotation hết hạn.
     */
    public static function canRespondToLine(
        ?string $rfqExpiredDate,
        ?string $quotationExpiredDate,
        ?string $estimatedQuotationDate,
        ?string $quotationStatus,
        ?string $itemStatus,
    ): bool {
        if (! self::isAwaitingResponseStatus($quotationStatus)) {
            return false;
        }
        if (! self::isAwaitingResponseStatus($itemStatus)) {
            return false;
        }
        if (self::isSupplierResponseLocked($rfqExpiredDate, $quotationExpiredDate, $quotationStatus)) {
            return false;
        }
        if (self::isSupplierLineResponseLockedByEstimatedDate($estimatedQuotationDate, $itemStatus)) {
            return false;
        }

        return true;
    }

    /**
     * Tiến độ phản hồi theo tập status dòng con (bỏ cancelled).
     *
     * @param  list<string>  $itemStatuses
     */
    public static function resolveResponseProgress(array $itemStatuses): string
    {
        $active = [];
        foreach ($itemStatuses as $status) {
            $s = trim((string) $status);
            if ($s === '' || $s === 'cancelled') {
                continue;
            }
            $active[] = $s;
        }

        if ($active === []) {
            return self::LINE_RESPONSE_FULL;
        }

        $awaiting = 0;
        $answered = 0;
        foreach ($active as $s) {
            if (self::isAwaitingResponseStatus($s) || $s === 'draft') {
                $awaiting++;
            } elseif (self::isAnsweredItemStatus($s) || $s === 'pending_evaluation' || $s === 'completed') {
                $answered++;
            }
        }

        if ($answered === 0) {
            return self::LINE_RESPONSE_UNANSWERED;
        }
        if ($awaiting === 0) {
            return self::LINE_RESPONSE_FULL;
        }

        return self::LINE_RESPONSE_PARTIAL;
    }

    public static function assertRfqNotExpiredForBuyerAction(object $request, string $field = 'id'): void
    {
        $expiredDate = trim((string) ($request->expired_date ?? ''));
        if ($expiredDate !== '' && self::isResponseDeadlinePassed($expiredDate)) {
            throw ValidationException::withMessages([
                $field => [__('api.quotation_request.val_rfq_expired_action_blocked')],
            ]);
        }
    }

    public static function assertQuotationNotExpiredForBuyerAction(
        ?string $quotationExpiredDate,
        string $field = 'expired_date',
    ): void {
        $quotationExpiredDate = trim((string) ($quotationExpiredDate ?? ''));
        if ($quotationExpiredDate !== '' && self::isResponseDeadlinePassed($quotationExpiredDate)) {
            throw ValidationException::withMessages([
                $field => [__('api.quotation_request.val_quotation_expired_action_blocked')],
            ]);
        }
    }

    public static function clampVatRate(mixed $vat): float
    {
        if ($vat === null || $vat === '') {
            return 0.0;
        }

        $value = (float) $vat;

        return max(0.0, min(100.0, $value));
    }
}
