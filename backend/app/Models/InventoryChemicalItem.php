<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InventoryChemicalItem extends Model
{
    protected $connection = 'procurement';

    protected $guarded = [
        'book_quantity',
        'book_quantity_updated_by_user_id',
        'book_quantity_updated_at',
    ];

    protected $casts = [
        'manufacturing_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'counting_date' => 'date:Y-m-d',
        'net_weight_per_unit' => 'decimal:6',
        'full_package_quantity' => 'decimal:6',
        'partial_package_quantity' => 'decimal:6',
        'partial_net_weight' => 'decimal:6',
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
