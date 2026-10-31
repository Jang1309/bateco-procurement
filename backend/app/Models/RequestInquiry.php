<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestInquiry extends Model
{
    protected $connection = 'procurement';

    protected $table = 'request_inquiries';

    protected $fillable = [
        'biz_doc_id_pr',
        'is_sent_mail',
    ];

    protected $casts = [
        'is_sent_mail' => 'boolean',
    ];
}
