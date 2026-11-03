<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationStatus;
use App\Models\QuoteDeadlineMailLog;
use App\Models\QuoteDeadlineChange;
use App\Notifications\QuoteManagement\QuoteDeadlineNotification;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Rules\QuoteManagementRule;
use App\Services\MailService;
use Carbon\Carbon;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

class QuoteDeadlineMailService
{
    public function __construct(
        private readonly MailService $mailService,
        private readonly QuotationRepository $quotationRepository,
    ) {}

    /**
     * A + B + line: nhắc T−3/T−1 theo hạn RFQ + mail khóa sớm theo hạn báo giá / ngày cần báo giá dòng.
     *
     * Không cần bảng log: mỗi mốc khớp đúng 1 ngày (T−3/T−1).
     * Soft-lock dùng catch-up (deadline < today) + quote_deadline_mail_logs để idempotent.
     *
     * @return array{reminders: int, soft_locks: int, line_soft_locks: int}
     */
    public function sendScheduledDeadlineMails(?Carbon $today = null): array
    {
        $today ??= Carbon::today();

        return [
            'reminders' => $this->sendRfqDeadlineReminders($today),
            'soft_locks' => $this->sendQuotationSoftLockMails($today),
            'line_soft_locks' => $this->sendQuotationLineSoftLockMails($today),
        ];
    }

    /**
     * C: sau khi job process-expired xử lý một RFQ (chỉ gọi khi vừa hủy/auto-complete).
     *
     * @param  list<int>  $cancelledQuotationIds
     */
    public function notifyAfterRfqExpiryProcessed(
        int $requestId,
        array $cancelledQuotationIds,
        bool $autoCompleted,
    ): void {
        $request = DB::connection('procurement')->table('quotation_requests')->where('id', $requestId)->first();
        if ($request === null) {
            return;
        }

        $requestCode = trim((string) ($request->code ?? ''));
        $requestCode = $requestCode !== '' ? $requestCode : '—';
        $expiredDate = trim((string) ($request->expired_date ?? ''));
        $picUserId = (int) ($request->person_in_charge_user_id ?? 0);
        $createdByUserId = (int) ($request->created_by_user_id ?? 0);
        $listUrlInternal = $this->quoteFrontendUrl('pmsx_quotation_requests');

        foreach (array_values(array_unique(array_filter($cancelledQuotationIds, static fn ($id) => (int) $id > 0))) as $quotationId) {
            $this->notifySupplierQuotation(
                (int) $quotationId,
                'quotation_rfq_expired_supplier',
                $expiredDate !== '' ? $expiredDate : null,
                'quotation_rfq_expired_supplier_mail_failed',
            );
        }

        if ($cancelledQuotationIds !== []) {
            $this->notifyInternal(
                $picUserId,
                $createdByUserId,
                'quotation_rfq_expired_internal',
                $listUrlInternal,
                $requestCode,
                $expiredDate !== '' ? $expiredDate : null,
                count($cancelledQuotationIds),
                ['request' => $requestCode],
                'quotation_rfq_expired_internal_mail_failed',
            );
        }

        if ($autoCompleted) {
            $this->notifyInternal(
                $picUserId,
                $createdByUserId,
                'quotation_rfq_auto_completed_internal',
                $listUrlInternal,
                $requestCode,
                $expiredDate !== '' ? $expiredDate : null,
                null,
                ['request' => $requestCode],
                'quotation_rfq_auto_completed_mail_failed',
            );
        }
    }

    private function sendRfqDeadlineReminders(Carbon $today): int
    {
        $sent = 0;
        $sent += $this->sendReminderForDaysBefore($today, 3, 'quotation_deadline_reminder_t3', false);
        $sent += $this->sendReminderForDaysBefore($today, 1, 'quotation_deadline_reminder_t1', true);

        return $sent;
    }

    private function sendReminderForDaysBefore(
        Carbon $today,
        int $daysBefore,
        string $mailKey,
        bool $notifyInternal,
    ): int {
        $targetExpired = $today->copy()->addDays($daysBefore)->toDateString();
        $rfqStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ]);
        $quotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);

        $requests = DB::connection('procurement')->table('quotation_requests')
            ->whereNotNull('expired_date')
            ->whereDate('expired_date', $targetExpired)
            ->whereIn('status_id', $rfqStatusIds)
            ->get(['id', 'code', 'expired_date', 'person_in_charge_user_id', 'created_by_user_id']);

        $sent = 0;
        $listUrlSupplier = $this->quoteFrontendUrl('supplier_quotations');
        $listUrlInternal = $this->quoteFrontendUrl('pmsx_quotation_requests');

        foreach ($requests as $request) {
            $requestCode = trim((string) ($request->code ?? ''));
            $requestCode = $requestCode !== '' ? $requestCode : '—';
            $expiredDate = trim((string) ($request->expired_date ?? $targetExpired));

            $quotations = DB::connection('procurement')->table('quotations')
                ->where('quotation_request_id', (int) $request->id)
                ->whereIn('status_id', $quotationStatusIds)
                ->get(['id', 'code', 'expired_date']);

            foreach ($quotations as $quotation) {
                $quotationId = (int) $quotation->id;
                $ctx = $this->quotationRepository->findMailContext($quotationId);
                $qCode = ($ctx['code'] ?? '') !== ''
                    ? $ctx['code']
                    : (trim((string) ($quotation->code ?? '')) !== '' ? trim((string) $quotation->code) : '—');
                $rCode = ($ctx['request_code'] ?? '') !== '' ? $ctx['request_code'] : $requestCode;

                $sent += $this->notifySupplierUsersForQuotation(
                    $quotationId,
                    $mailKey,
                    $rCode,
                    $qCode,
                    $expiredDate,
                    $listUrlSupplier,
                    'quotation_deadline_reminder_mail_failed',
                );
            }

            if ($notifyInternal && $quotations->isNotEmpty()) {
                $sent += $this->notifyInternal(
                    (int) ($request->person_in_charge_user_id ?? 0),
                    (int) ($request->created_by_user_id ?? 0),
                    'quotation_deadline_reminder_t1_internal',
                    $listUrlInternal,
                    $requestCode,
                    $expiredDate,
                    $quotations->count(),
                    ['request' => $requestCode],
                    'quotation_deadline_reminder_t1_internal_mail_failed',
                ) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * Catch-up: hạn phiếu < hôm nay (không chỉ yesterday); RFQ vẫn còn hạn.
     * Idempotent qua quote_deadline_mail_logs; re-check trước khi gửi.
     */
    private function sendQuotationSoftLockMails(Carbon $today): int
    {
        $quotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);
        $rfqOpenStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ]);

        $rows = DB::connection('procurement')->table('quotations as q')
            ->join('quotation_requests as qr', 'qr.id', '=', 'q.quotation_request_id')
            ->whereIn('q.status_id', $quotationStatusIds)
            ->whereIn('qr.status_id', $rfqOpenStatusIds)
            ->whereNotNull('q.expired_date')
            ->whereDate('q.expired_date', '<', $today->toDateString())
            ->where(function ($q) use ($today): void {
                $q->whereNull('qr.expired_date')
                    ->orWhereDate('qr.expired_date', '>=', $today->toDateString());
            })
            ->select([
                'q.id as quotation_id',
                'q.expired_date as quotation_expired_date',
                'q.status_id as quotation_status_id',
                'qr.id as request_id',
                'qr.code as request_code',
                'qr.expired_date as rfq_expired_date',
            ])
            ->get();

        $sent = 0;
        $listUrl = $this->quoteFrontendUrl('supplier_quotations');
        
        foreach ($rows as $row) {
            $quotationId = (int) $row->quotation_id;
            $qExpired = trim((string) ($row->quotation_expired_date ?? ''));
            if ($qExpired === '' || ! QuoteManagementRule::isResponseDeadlinePassed($qExpired)) {
                continue;
            }

            $rfqExpired = trim((string) ($row->rfq_expired_date ?? ''));
            if ($rfqExpired !== '' && QuoteManagementRule::isResponseDeadlinePassed($rfqExpired)) {
                continue;
            }

            // Re-check live state before enqueue.
            $live = DB::connection('procurement')->table('quotations as q')
                ->join('quotation_requests as qr', 'qr.id', '=', 'q.quotation_request_id')
                ->where('q.id', $quotationId)
                ->first([
                    'q.status_id',
                    'q.expired_date',
                    'qr.expired_date as rfq_expired_date',
                ]);
            if ($live === null) {
                continue;
            }
            $liveStatus = QuotationStatus::slugOf((int) $live->status_id);
            if (! QuoteManagementRule::isSupplierResponseLocked(
                isset($live->rfq_expired_date) ? (string) $live->rfq_expired_date : null,
                isset($live->expired_date) ? (string) $live->expired_date : null,
                $liveStatus,
            )) {
                continue;
            }

            $ctx = $this->quotationRepository->findMailContext($quotationId);
            $requestCode = ($ctx['request_code'] ?? '') !== ''
                ? $ctx['request_code']
                : (trim((string) ($row->request_code ?? '')) !== '' ? trim((string) $row->request_code) : '—');
            $quotationCode = ($ctx['code'] ?? '') !== '' ? $ctx['code'] : '—';
            $deadlineDate = QuoteManagementRule::normalizeDateString($qExpired);

            $sent += $this->notifySupplierUsersForQuotation(
                $quotationId,
                'quotation_soft_lock',
                $requestCode,
                $quotationCode,
                $qExpired,
                $listUrl,
                'quotation_soft_lock_mail_failed',
                null,
                $deadlineDate,
                (int) ($row->request_id ?? 0),
                null
            );
        }

        return $sent;
    }

    /**
     * Soft-lock theo dòng: EstimatedQuotationDate < hôm nay (catch-up), null bỏ qua;
     * phiếu + RFQ vẫn còn hạn; dòng còn chờ phản hồi. Idempotent + re-check trước gửi.
     */
    private function sendQuotationLineSoftLockMails(Carbon $today): int
    {
        $itemStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);
        $quotationStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_RETURNED,
        ]);
        $rfqOpenStatusIds = QuotationStatus::idsOf([
            QuotationStatus::SLUG_PENDING_RESPONSE,
            QuotationStatus::SLUG_PENDING_EVALUATION,
        ]);

        $rows = DB::connection('procurement')->table('quotation_items as qi')
            ->join('quotations as q', 'q.id', '=', 'qi.quotation_id')
            ->join('quotation_requests as qr', 'qr.id', '=', 'q.quotation_request_id')
            ->whereIn('qi.status_id', $itemStatusIds)
            ->whereIn('q.status_id', $quotationStatusIds)
            ->whereIn('qr.status_id', $rfqOpenStatusIds)
            ->where(function ($q) use ($today): void {
                $q->whereNull('q.expired_date')
                    ->orWhereDate('q.expired_date', '>=', $today->toDateString());
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('qr.expired_date')
                    ->orWhereDate('qr.expired_date', '>=', $today->toDateString());
            })
            ->whereNotNull('qi.row_id_qr')
            ->where('qi.row_id_qr', '!=', '')
            ->select([
                'qi.id as item_id',
                'qi.row_id_qr',
                'qi.status_id as item_status_id',
                'q.id as quotation_id',
                'q.expired_date as quotation_expired_date',
                'q.status_id as quotation_status_id',
                'qr.id as request_id',
                'qr.code as request_code',
                'qr.expired_date as rfq_expired_date',
            ])
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }

        $rowIds = $rows
            ->map(static fn ($row) => QuotationRepository::normalizeRowIdQr($row->row_id_qr ?? null))
            ->filter(static fn (string $id) => $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($rowIds === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));
        $detailsByRowId = [];
        foreach (DB::connection('bravo')
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Item WITH (NOLOCK)'), 'B30BizDocDetail.ItemId', '=', 'B20Item.Id')
            ->whereRaw('CONVERT(VARCHAR(64), B30BizDocDetail.RowId) IN ('.$placeholders.')', $rowIds)
            ->selectRaw('
                CONVERT(VARCHAR(64), B30BizDocDetail.RowId) AS row_id,
                B30BizDocDetail.EstimatedQuotationDate AS estimated_quotation_date,
                B20Item.code AS item_code
            ')
            ->get() as $detail) {
            $detailsByRowId[trim((string) $detail->row_id)] = $detail;
        }

        $sent = 0;
        $listUrl = $this->quoteFrontendUrl('supplier_quotations');
        
        foreach ($rows as $row) {
            $rowId = QuotationRepository::normalizeRowIdQr($row->row_id_qr ?? null);
            if ($rowId === '' || ! isset($detailsByRowId[$rowId])) {
                continue;
            }

            $detail = $detailsByRowId[$rowId];
            $raw = $detail->estimated_quotation_date ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            if ($raw instanceof \DateTimeInterface) {
                $estimated = $raw->format('Y-m-d');
            } else {
                try {
                    $estimated = QuoteManagementRule::normalizeDateString((string) $raw);
                } catch (Throwable) {
                    continue;
                }
            }

            // Catch-up: mọi deadline đã qua (< today), không chỉ yesterday.
            if ($estimated >= $today->toDateString()) {
                continue;
            }
            if (! QuoteManagementRule::isResponseDeadlinePassed($estimated)) {
                continue;
            }

            $rfqExpired = isset($row->rfq_expired_date) ? (string) $row->rfq_expired_date : null;
            $qExpired = isset($row->quotation_expired_date) ? (string) $row->quotation_expired_date : null;
            $qStatus = QuotationStatus::slugOf((int) $row->quotation_status_id);
            $itemStatus = QuotationStatus::slugOf((int) $row->item_status_id);

            // Re-check: nếu buyer vừa gia hạn hoặc NCC vừa phản hồi → bỏ qua mail stale.
            if (QuoteManagementRule::canRespondToLine($rfqExpired, $qExpired, $estimated, $qStatus, $itemStatus)) {
                continue;
            }
            if (! QuoteManagementRule::isAwaitingResponseStatus($itemStatus)) {
                continue;
            }
            if (QuoteManagementRule::isSupplierResponseLocked($rfqExpired, $qExpired, $qStatus)) {
                // Header đã khóa — soft-lock mail cấp phiếu lo; không gửi trùng cấp dòng.
                continue;
            }

            $quotationId = (int) $row->quotation_id;
            $ctx = $this->quotationRepository->findMailContext($quotationId);
            $requestCode = ($ctx['request_code'] ?? '') !== ''
                ? $ctx['request_code']
                : (trim((string) ($row->request_code ?? '')) !== '' ? trim((string) $row->request_code) : '—');
            $quotationCode = ($ctx['code'] ?? '') !== '' ? $ctx['code'] : '—';
            $itemCode = trim((string) ($detail->item_code ?? ''));
            if ($itemCode === '') {
                $itemCode = '—';
            }

            $sent += $this->notifySupplierUsersForQuotation(
                $quotationId,
                'quotation_line_soft_lock',
                $requestCode,
                $quotationCode,
                $estimated,
                $listUrl,
                'quotation_line_soft_lock_mail_failed',
                $itemCode,
                $estimated,
                (int) ($row->request_id ?? 0),
                (int) ($row->item_id ?? 0)
            );
        }

        return $sent;
    }

    private function notifySupplierQuotation(
        int $quotationId,
        string $mailKey,
        ?string $expiredDate,
        string $logKey,
    ): void {
        $ctx = $this->quotationRepository->findMailContext($quotationId);
        if ($ctx === null) {
            return;
        }

        $requestCode = ($ctx['request_code'] ?? '') !== '' ? $ctx['request_code'] : '—';
        $quotationCode = ($ctx['code'] ?? '') !== '' ? $ctx['code'] : '—';

        $this->notifySupplierUsersForQuotation(
            $quotationId,
            $mailKey,
            $requestCode,
            $quotationCode,
            $expiredDate,
            $this->quoteFrontendUrl('supplier_quotations'),
            $logKey,
        );
    }

    private function notifySupplierUsersForQuotation(
        int $quotationId,
        string $mailKey,
        string $requestCode,
        string $quotationCode,
        ?string $expiredDate,
        string $listUrl,
        string $logKey,
        ?string $itemCode = null,
        ?string $deadlineDate = null,
        ?int $requestId = null,
        ?int $itemId = null,
    ): int {
        $row = DB::connection('procurement')->table('quotations')->where('id', $quotationId)->first(['biz_doc_id_qr']);
        if ($row === null) {
            return 0;
        }

        $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
        $customerId = (int) ($this->quotationRepository->mapBizDocFields([$bizDocId])[$bizDocId]['customer_id'] ?? 0);
        if ($customerId <= 0) {
            return 0;
        }

        $deadlineDate = $deadlineDate !== null && trim($deadlineDate) !== ''
            ? QuoteManagementRule::normalizeDateString($deadlineDate)
            : ($expiredDate !== null && trim($expiredDate) !== ''
                ? QuoteManagementRule::normalizeDateString($expiredDate)
                : Carbon::today()->toDateString());

        $sent = 0;
        $seen = [];
        $slotQuotationId = $quotationId > 0 ? $quotationId : 0;
        $slotItemId = $itemId !== null && $itemId > 0 ? $itemId : 0;

        foreach ($this->querySupplierUserRecipients([$customerId]) as $user) {
            $userId = (int) $user->id;
            $email = $this->mailService->resolveRecipientByUserId($userId);
            if ($email === null || isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;

            $mailLogId = $this->claimMailSlot(
                $mailKey,
                $userId,
                $deadlineDate,
                $slotQuotationId,
                $slotItemId,
                $requestId !== null && $requestId > 0 ? $requestId : null,
            );
            if ($mailLogId === null) {
                continue;
            }

            try {
                $this->mailService->queue(
                    $email,
                    new QuoteDeadlineNotification(
                        $mailKey,
                        $this->quoteMailLocaleForUser($userId),
                        $listUrl,
                        $requestCode,
                        $quotationCode,
                        $expiredDate,
                        null,
                        [
                            'request' => $requestCode,
                            'quotation' => $quotationCode,
                            'item' => $itemCode ?? '',
                        ],
                        [
                            'item' => $itemCode ?? '',
                        ],
                        $itemCode,
                    ),
                    $logKey,
                    [
                        'quotation_id' => $quotationId,
                        'user_id' => $userId,
                        'mail_log_id' => $mailLogId,
                        'mail_unique_id' => 'deadline:'.$mailKey.':'.$mailLogId,
                    ],
                );
                $this->markMailQueued($mailLogId);
                $sent++;
            } catch (Throwable $e) {
                $this->markMailFailed($mailLogId, $e->getMessage());
                $this->releaseMailSlot(
                    $mailKey,
                    $userId,
                    $deadlineDate,
                    $slotQuotationId,
                    $slotItemId,
                );
            }
        }

        return $sent;
    }

    private function notifyInternal(
        int $picUserId,
        int $createdByUserId,
        string $mailKey,
        string $listUrl,
        string $requestCode,
        ?string $expiredDate,
        ?int $pendingCount,
        array $subjectParams,
        string $logKey,
    ): bool {
        if ($picUserId <= 0) {
            return false;
        }

        $email = $this->mailService->resolveRecipientByUserId($picUserId);
        if ($email === null) {
            return false;
        }

        $this->sendQuoteMail(
            $email,
            new QuoteDeadlineNotification(
                $mailKey,
                $this->quoteMailLocaleForUser($picUserId),
                $listUrl,
                $requestCode,
                null,
                $expiredDate,
                $pendingCount,
                $subjectParams,
            ),
            $logKey,
            ['pic_user_id' => $picUserId],
            $this->mailService->resolveCcExcludingToUser($createdByUserId, $picUserId),
        );

        return true;
    }

    /**
     * @param  list<int>  $customerIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function querySupplierUserRecipients(array $customerIds)
    {
        $customerIds = array_values(array_filter(array_map(static fn ($id) => (int) $id, $customerIds), static fn ($id) => $id > 0));
        if ($customerIds === []) {
            return collect();
        }

        return app(\App\Repositories\UserRepository::class)->supplierRecipientRows($customerIds);
    }

    private function quoteFrontendUrl(string $pathKey): string
    {
        $paths = config('app.frontend_paths', []);
        $arr = is_array($paths) ? $paths : [];
        $path = is_string($arr[$pathKey] ?? null) ? $arr[$pathKey] : '';

        return rtrim((string) config('app.procurement_url', config('app.url')), '/').$path;
    }

    private function quoteMailLocale(?string $locale): string
    {
        return in_array($locale, ['en', 'vi'], true) ? $locale : 'vi';
    }

    private function quoteMailLocaleForUser(int $userId): string
    {
        $raw = app(\App\Services\AuthIdentityClient::class)->call('user_language', ['id' => $userId]);

        return $this->quoteMailLocale(is_string($raw) ? $raw : null);
    }

    /**
     * @param  string|list<string>  $to
     * @param  string|list<string>  $cc
     * @param  array<string, mixed>  $logContext
     */
    private function sendQuoteMail(
        string|array $to,
        Notification $notification,
        string $logKey,
        array $logContext = [],
        string|array $cc = [],
    ): void {
        try {
            $this->mailService->queue($to, $notification, $logKey, $logContext, $cc);
        } catch (Throwable) {
        }
    }

    // -------------------------------------------------------------------------
    // Inlined: deadline audit / mail slots / estimated-date outbox
    // (was QuoteDeadlineAuditService)
    // -------------------------------------------------------------------------

    public const MAIL_STATUS_CLAIMED = 'claimed';

    public const MAIL_STATUS_QUEUED = 'queued';

    public const MAIL_STATUS_SENT = 'sent';

    public const MAIL_STATUS_FAILED = 'failed';

    /** Default stale reclaim window (seconds). Prefer config services.quote_management.mail_stale_seconds. */
    public const MAIL_STALE_SECONDS = 900;

    /** Effective stale reclaim window from config (min 60s), fallback to MAIL_STALE_SECONDS. */
    public static function mailStaleSeconds(): int
    {
        try {
            $value = config('services.quote_management.mail_stale_seconds', self::MAIL_STALE_SECONDS);
        } catch (Throwable) {
            return self::MAIL_STALE_SECONDS;
        }

        return max(60, (int) ($value ?? self::MAIL_STALE_SECONDS));
    }

    public const BRAVO_SYNC_PENDING_AUDIT = 'pending_audit';

    public const BRAVO_SYNC_SYNCED = 'synced';

    public const BRAVO_SYNC_FAILED = 'failed';

    public const BRAVO_SYNC_CONFLICT = 'conflict';

    private const BRAVO_CONNECTION = 'bravo';

    public function logChange(
        string $entityType,
        int $entityId,
        ?string $oldValue,
        ?string $newValue,
        ?int $actorUserId = null,
        string $field = 'expired_date',
        ?string $reason = null,
    ): void {
        $old = $oldValue !== null ? trim($oldValue) : null;
        $new = $newValue !== null ? trim($newValue) : null;
        if ($old === '') {
            $old = null;
        }
        if ($new === '') {
            $new = null;
        }
        if ($old === $new) {
            return;
        }

        QuoteDeadlineChange::query()->create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
            'actor_user_id' => $actorUserId,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    /**
     * Claim a send slot. Returns log id when claimed, or null when already owned by a non-failed / non-stale row.
     * Failed and stale claimed/queued rows are reclaimable. Sent is never reclaimed.
     */
    public function claimMailSlot(
        string $mailKey,
        int $recipientUserId,
        string $deadlineDate,
        ?int $quotationId = null,
        ?int $quotationItemId = null,
        ?int $quotationRequestId = null,
    ): ?int {
        $quotationId = $quotationId ?? 0;
        $quotationItemId = $quotationItemId ?? 0;

        try {
            $existing = DB::connection('procurement')->table('quote_deadline_mail_logs')
                ->where('mail_key', $mailKey)
                ->where('quotation_id', $quotationId)
                ->where('quotation_item_id', $quotationItemId)
                ->where('recipient_user_id', $recipientUserId)
                ->whereDate('deadline_date', $deadlineDate)
                ->first();

            if ($existing !== null) {
                $status = (string) ($existing->status ?? self::MAIL_STATUS_SENT);
                if ($status === self::MAIL_STATUS_SENT) {
                    return null;
                }

                $reclaimable = $status === self::MAIL_STATUS_FAILED
                    || $this->isStaleClaimOrQueued($existing);

                if (! $reclaimable) {
                    return null;
                }

                DB::connection('procurement')->table('quote_deadline_mail_logs')->where('id', (int) $existing->id)->update([
                    'status' => self::MAIL_STATUS_CLAIMED,
                    'claimed_at' => now(),
                    'queued_at' => null,
                    'sent_at' => null,
                    'failed_at' => null,
                    'last_error' => null,
                    'attempt_count' => (int) ($existing->attempt_count ?? 0) + 1,
                    'quotation_request_id' => $quotationRequestId,
                ]);

                return (int) $existing->id;
            }

            $id = DB::connection('procurement')->table('quote_deadline_mail_logs')->insertGetId([
                'mail_key' => $mailKey,
                'quotation_id' => $quotationId,
                'quotation_item_id' => $quotationItemId,
                'quotation_request_id' => $quotationRequestId,
                'recipient_user_id' => $recipientUserId,
                'deadline_date' => $deadlineDate,
                'status' => self::MAIL_STATUS_CLAIMED,
                'claimed_at' => now(),
                'sent_at' => null,
                'attempt_count' => 1,
            ]);

            return (int) $id;
        } catch (Throwable) {
            // Table/columns may not exist yet — fail open without idempotency.
            return 0;
        }
    }

    /**
     * @param  object{status?: mixed, claimed_at?: mixed, queued_at?: mixed}  $row
     */
    public function isStaleClaimOrQueued(object $row): bool
    {
        $status = (string) ($row->status ?? '');
        if ($status !== self::MAIL_STATUS_CLAIMED && $status !== self::MAIL_STATUS_QUEUED) {
            return false;
        }

        $anchor = $status === self::MAIL_STATUS_QUEUED
            ? ($row->queued_at ?? $row->claimed_at ?? null)
            : ($row->claimed_at ?? null);

        if ($anchor === null || trim((string) $anchor) === '') {
            return true;
        }

        try {
            return Carbon::parse((string) $anchor)->lte(now()->subSeconds(self::mailStaleSeconds()));
        } catch (Throwable) {
            return true;
        }
    }

    public function markMailQueued(int $mailLogId): void
    {
        if ($mailLogId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_deadline_mail_logs')
                ->where('id', $mailLogId)
                ->where('status', '!=', self::MAIL_STATUS_SENT)
                ->update([
                    'status' => self::MAIL_STATUS_QUEUED,
                    'queued_at' => now(),
                ]);
        } catch (Throwable) {
        }
    }

    public function markMailSent(int $mailLogId): void
    {
        if ($mailLogId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_deadline_mail_logs')->where('id', $mailLogId)->update([
                'status' => self::MAIL_STATUS_SENT,
                'sent_at' => now(),
                'failed_at' => null,
                'last_error' => null,
            ]);
        } catch (Throwable) {
        }
    }

    public function markMailFailed(int $mailLogId, string $error): void
    {
        if ($mailLogId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_deadline_mail_logs')
                ->where('id', $mailLogId)
                ->where('status', '!=', self::MAIL_STATUS_SENT)
                ->update([
                    'status' => self::MAIL_STATUS_FAILED,
                    'failed_at' => now(),
                    'last_error' => mb_substr($error, 0, 500),
                ]);
        } catch (Throwable) {
        }
    }

    /**
     * Undo a claimed/queued slot when enqueue fails so the next job run can retry.
     */
    public function releaseMailSlot(
        string $mailKey,
        int $recipientUserId,
        string $deadlineDate,
        ?int $quotationId = null,
        ?int $quotationItemId = null,
    ): void {
        try {
            DB::connection('procurement')->table('quote_deadline_mail_logs')
                ->where('mail_key', $mailKey)
                ->where('recipient_user_id', $recipientUserId)
                ->whereDate('deadline_date', $deadlineDate)
                ->where('quotation_id', $quotationId ?? 0)
                ->where('quotation_item_id', $quotationItemId ?? 0)
                ->whereIn('status', [self::MAIL_STATUS_CLAIMED, self::MAIL_STATUS_QUEUED, self::MAIL_STATUS_FAILED])
                ->delete();
        } catch (Throwable) {
        }
    }

    public function hasMailSlot(
        string $mailKey,
        int $recipientUserId,
        string $deadlineDate,
        ?int $quotationId = null,
        ?int $quotationItemId = null,
    ): bool {
        try {
            $row = QuoteDeadlineMailLog::query()
                ->where('mail_key', $mailKey)
                ->where('recipient_user_id', $recipientUserId)
                ->whereDate('deadline_date', $deadlineDate)
                ->where('quotation_id', $quotationId ?? 0)
                ->where('quotation_item_id', $quotationItemId ?? 0)
                ->whereIn('status', [
                    self::MAIL_STATUS_CLAIMED,
                    self::MAIL_STATUS_QUEUED,
                    self::MAIL_STATUS_SENT,
                ])
                ->first();

            if ($row === null) {
                return false;
            }

            $status = (string) ($row->status ?? '');
            if ($status === self::MAIL_STATUS_SENT) {
                return true;
            }

            // Stale claimed/queued do not block catch-up (reclaimable).
            return ! $this->isStaleClaimOrQueued($row);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Record Bravo EstimatedQuotationDate intent before/after dual-write.
     */
    public function createEstimatedDateSyncOutbox(
        int $quotationItemId,
        string $rowIdQr,
        ?string $oldValue,
        ?string $newValue,
        ?int $actorUserId = null,
    ): int {
        try {
            return (int) DB::connection('procurement')->table('quote_estimated_date_sync_outbox')->insertGetId([
                'quotation_item_id' => $quotationItemId,
                'row_id_qr' => $rowIdQr,
                'old_value' => $oldValue,
                'new_value' => $newValue,
                'actor_user_id' => $actorUserId,
                'status' => self::BRAVO_SYNC_PENDING_AUDIT,
                'last_error' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
            return 0;
        }
    }

    public function markEstimatedDateSyncSynced(int $outboxId): void
    {
        if ($outboxId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_estimated_date_sync_outbox')->where('id', $outboxId)->update([
                'status' => self::BRAVO_SYNC_SYNCED,
                'last_error' => null,
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
        }
    }

    public function markEstimatedDateSyncFailed(int $outboxId, string $error): void
    {
        if ($outboxId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_estimated_date_sync_outbox')->where('id', $outboxId)->update([
                'status' => self::BRAVO_SYNC_FAILED,
                'last_error' => mb_substr($error, 0, 500),
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
        }
    }

    public function markEstimatedDateSyncConflict(int $outboxId, string $error): void
    {
        if ($outboxId <= 0) {
            return;
        }
        try {
            DB::connection('procurement')->table('quote_estimated_date_sync_outbox')->where('id', $outboxId)->update([
                'status' => self::BRAVO_SYNC_CONFLICT,
                'last_error' => mb_substr($error, 0, 500),
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
        }
    }

    /**
     * Compare expected outbox new_value with current Bravo EstimatedQuotationDate.
     * Returns synced | conflict.
     */
    public function resolveEstimatedDateReconcileOutcome(?string $expectedNew, ?string $currentBravo): string
    {
        $expected = $this->normalizeOptionalDate($expectedNew);
        $current = $this->normalizeOptionalDate($currentBravo);

        return $expected === $current
            ? self::BRAVO_SYNC_SYNCED
            : self::BRAVO_SYNC_CONFLICT;
    }

    public function normalizeOptionalDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return QuoteManagementRule::normalizeDateString($trimmed);
        } catch (Throwable) {
            return $trimmed;
        }
    }

    /**
     * Complete local audit for outbox rows left pending after Bravo succeeded.
     * Re-reads Bravo before auditing; diverged values become conflict (no wrong audit).
     *
     * @param  (callable(string): (?string))|null  $bravoReader  Optional inject for tests: row_id_qr → Y-m-d|null
     * @return array{synced: int, conflict: int, failed: int}
     */
    public function reconcilePendingEstimatedDateAudits(int $limit = 100, ?callable $bravoReader = null): array
    {
        $result = ['synced' => 0, 'conflict' => 0, 'failed' => 0];

        try {
            $rows = DB::connection('procurement')->table('quote_estimated_date_sync_outbox')
                ->where('status', self::BRAVO_SYNC_PENDING_AUDIT)
                ->orderBy('id')
                ->limit(max(1, $limit))
                ->get();
        } catch (Throwable) {
            return $result;
        }

        $reader = $bravoReader ?? fn (string $rowIdQr): ?string => $this->readBravoEstimatedQuotationDate($rowIdQr);

        foreach ($rows as $row) {
            $outboxId = (int) $row->id;
            try {
                $expectedNew = $row->new_value !== null ? (string) $row->new_value : null;
                $currentBravo = $reader((string) $row->row_id_qr);
                $outcome = $this->resolveEstimatedDateReconcileOutcome($expectedNew, $currentBravo);

                if ($outcome === self::BRAVO_SYNC_CONFLICT) {
                    $this->markEstimatedDateSyncConflict(
                        $outboxId,
                        'bravo_value_diverged:expected='.($expectedNew ?? 'null').';actual='.($currentBravo ?? 'null'),
                    );
                    $result['conflict']++;

                    continue;
                }

                $this->logChange(
                    'quotation_item',
                    (int) $row->quotation_item_id,
                    $row->old_value !== null ? (string) $row->old_value : null,
                    $expectedNew,
                    $row->actor_user_id !== null ? (int) $row->actor_user_id : null,
                    'estimated_quotation_date',
                    'reconcile_pending_audit',
                );
                $this->markEstimatedDateSyncSynced($outboxId);
                $result['synced']++;
            } catch (Throwable $e) {
                $this->markEstimatedDateSyncFailed($outboxId, $e->getMessage());
                $result['failed']++;
            }
        }

        return $result;
    }

    private function readBravoEstimatedQuotationDate(string $rowIdQr): ?string
    {
        $raw = DB::connection(self::BRAVO_CONNECTION)
            ->table(DB::raw('B30BizDocDetail WITH (NOLOCK)'))
            ->whereRaw('CONVERT(VARCHAR(64), RowId) = ?', [$rowIdQr])
            ->value('EstimatedQuotationDate');

        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }
        if ($raw === null || $raw === '') {
            return null;
        }

        return $this->normalizeOptionalDate((string) $raw);
    }
}
