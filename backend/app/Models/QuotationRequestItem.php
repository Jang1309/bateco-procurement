<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationRequestItem extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_request_items';

    protected $fillable = [
        'quotation_request_id',
        'arr_row_id_pr',
        'status_id',
        'cancel_reason',
    ];

    protected $casts = [
        'arr_row_id_pr' => 'array',
    ];

    public function quotationRequest(): BelongsTo
    {
        return $this->belongsTo(QuotationRequest::class, 'quotation_request_id', 'id');
    }
}
