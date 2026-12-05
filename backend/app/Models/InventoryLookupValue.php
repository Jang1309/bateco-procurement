<?php

namespace App\Models;

use App\Support\LocalizedCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLookupValue extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'lookup_type_id',
        'code',
        'name_vi',
        'name_en',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = [
        'name',
    ];

    public function getNameAttribute(): string
    {
        return LocalizedCatalog::resolveName(
            $this->attributes['name_vi'] ?? null,
            $this->attributes['name_en'] ?? null,
        );
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(InventoryLookupType::class, 'lookup_type_id');
    }
}
