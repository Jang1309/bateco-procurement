<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotations extends Model
{
    protected $connection = 'procurement';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_RESPONSE = 'pending_response';

    public const STATUS_PENDING_EVALUATION = 'pending_evaluation';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'quotations';

    protected $fillable = [
        'quotation_request_id',
        'biz_doc_id_qr',
        'expired_date',
        'status_id',
        'responder',
    ];

    protected $casts = [
        'expired_date' => 'date:Y-m-d',
    ];

    public function quotationRequest(): BelongsTo
    {
        return $this->belongsTo(QuotationRequest::class, 'quotation_request_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class, 'quotation_id', 'id');
    }

    public function responderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder', 'id');
    }
}
