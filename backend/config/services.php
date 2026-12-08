<?php

return [

    'ai' => [
        'model' => env('AI_MODEL'),
        'api_key' => env('AI_API_KEY'),
        'base_url' => env('AI_BASE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quote management
    |--------------------------------------------------------------------------
    |
    | Claimed/queued deadline-mail slots older than mail_stale_seconds become
    | reclaimable. Sent slots are never reclaimed. Keep >= queue backlog SLA.
    | Minimum enforced at read-time is 60 seconds.
    |
    | QC needs_ops: cancel with bound QC cannot invent Bravo void/cancel.
    | Outbox cancel_sync stays needs_ops as terminal audit — not user-facing,
    | not auto-retried. Optional SLA log/mail for ops.
    |
    | After Phase A commits, the Review row holds an exclusive active_op.
    | Stale lease is raised to at least bravo_query_timeout + buffer.
    |
    */
    'quote_management' => [
        'mail_stale_seconds' => 900,

        'qc_needs_ops' => [
            'default_owner' => 'procurement-ops',
            'sla_hours' => 24,
            'alert_channel' => 'log', // log | mail
            'alert_mail_to' => null,
        ],

        'operation_stale_seconds' => 600,
        'bravo_query_timeout_seconds' => 120,
        'operation_stale_buffer_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | PR document scanners (PurHH / PurTT / PurNL)
    |--------------------------------------------------------------------------
    */
    'pr_document' => [
        'scan_batch_size' => 500,
        'scan_max_batches' => 5,
        'recovery_batch_size' => 200,
        'max_queued_per_run' => 200,
        'employee_lookup_chunk' => 500,
        'slow_scan_ms' => 2000,
        'qr_scan_batch_size' => 500,
        'qr_scan_max_batches' => 5,
        'qr_max_created_per_run' => 100,
    ],

    'identity' => [
        'url' => env('AUTH_INTERNAL_URL'),
        'client_id' => env('SSO_PROCUREMENT_CLIENT_ID', 'procurement-web'),
        'client_secret' => env('SSO_PROCUREMENT_CLIENT_SECRET'),
        // Giây lưu kết quả kiểm tra token thành công (theo hash token). Token bị thu hồi còn dùng được tối đa bằng giá trị này. 0 = tắt.
        'introspect_cache_seconds' => 60,
    ],

    /** @deprecated Use pr_document */
    'request_inquiry' => [
        'scan_batch_size' => 500,
        'scan_max_batches' => 5,
        'recovery_batch_size' => 200,
        'max_queued_per_run' => 200,
        'employee_lookup_chunk' => 500,
        'slow_scan_ms' => 2000,
        'qr_scan_batch_size' => 500,
        'qr_scan_max_batches' => 5,
        'qr_max_created_per_run' => 100,
    ],

];
