<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventorySession extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $connection = 'procurement';

    protected $fillable = [
        'code',
        'name',
        'warehouse_id',
        'start_date',
        'end_date',
        'status',
        'description',
        'created_by_user_id',
        'completed_by_user_id',
        'completed_at',
        'cancelled_by_user_id',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(InventorySessionMember::class, 'inventory_session_id');
    }

    public function chemicals(): HasMany
    {
        return $this->hasMany(InventoryChemicalItem::class, 'inventory_session_id');
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(InventoryEquipmentItem::class, 'inventory_session_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(InventoryActivityLog::class, 'inventory_session_id');
    }
}
