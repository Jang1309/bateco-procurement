<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationRequest extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_requests';

    protected $fillable = [
        'code',
        'request_date',
        'expired_date',
        'cancel_reason',
        'status_id',
        'created_by_user_id',
        'person_in_charge_user_id',
    ];

    protected $casts = [
        'request_date' => 'date:Y-m-d',
        'expired_date' => 'date:Y-m-d',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(QuotationRequestItem::class, 'quotation_request_id', 'id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotations::class, 'quotation_request_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function personInCharge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_in_charge_user_id', 'id');
    }
}
