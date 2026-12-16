<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_items';

    protected $fillable = [
        'quotation_id',
        'quotation_request_item_id',
        'status_id',
        'row_id_qr',
        'lead_time_days',
        'origin',
        'manufacturer',
        'invoice_item_name',
        'quote_valid_until',
        'supplier_unit',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotations::class, 'quotation_id', 'id');
    }

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(QuotationRequestItem::class, 'quotation_request_item_id', 'id');
    }
}
