<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InventoryEquipmentItem extends Model
{
    protected $connection = 'procurement';

    protected $guarded = [
        'book_quantity',
        'book_quantity_updated_by_user_id',
        'book_quantity_updated_at',
    ];

    protected $casts = [
        'manufacturing_year' => 'integer',
        'counting_date' => 'date:Y-m-d',
        'actual_quantity' => 'decimal:6',
        'book_quantity' => 'decimal:6',
        'book_quantity_updated_at' => 'datetime',
        'counted_at' => 'datetime',
        'supervised_at' => 'datetime',
        'version' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(InventorySession::class, 'inventory_session_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(InventoryAttachment::class, 'attachable');
    }
}
