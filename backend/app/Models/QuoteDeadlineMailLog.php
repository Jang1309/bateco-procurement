<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteDeadlineMailLog extends Model
{
    protected $connection = 'procurement';

    public $timestamps = false;

    protected $table = 'quote_deadline_mail_logs';

    protected $fillable = [
        'mail_key',
        'quotation_id',
        'quotation_item_id',
        'quotation_request_id',
        'recipient_user_id',
        'deadline_date',
        'status',
        'claimed_at',
        'queued_at',
        'sent_at',
        'failed_at',
        'last_error',
        'attempt_count',
    ];

    protected $casts = [
        'deadline_date' => 'date:Y-m-d',
        'claimed_at' => 'datetime',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
