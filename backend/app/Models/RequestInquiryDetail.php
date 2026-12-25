<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestInquiryDetail extends Model
{
    protected $connection = 'procurement';

    protected $table = 'request_inquiries_detail';

    protected $fillable = [
        'request_inquiry_id',
        'biz_doc_id_pr',
        'row_id_pr',
        'doc_status',
    ];

    public function requestInquiry(): BelongsTo
    {
        return $this->belongsTo(RequestInquiry::class);
    }
}
