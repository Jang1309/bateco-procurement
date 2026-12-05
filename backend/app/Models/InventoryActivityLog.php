<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'procurement';

    protected $fillable = [
        'inventory_session_id',
        'subject_type',
        'subject_id',
        'action',
        'old_values',
        'new_values',
        'user_id',
        'ip_address',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Inventory activity logs are immutable.');
        });
        static::deleting(function (): void {
            throw new \LogicException('Inventory activity logs are immutable.');
        });
    }
}
