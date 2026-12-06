<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryLookupType extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'code',
        'name',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(InventoryLookupValue::class, 'lookup_type_id');
    }
}
