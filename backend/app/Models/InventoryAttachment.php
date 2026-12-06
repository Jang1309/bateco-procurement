<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryAttachment extends Model
{
    public const TYPE_CHEMICAL = 'chemical';

    public const TYPE_EQUIPMENT = 'equipment';

    protected $connection = 'procurement';

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'original_name',
        'file_name',
        'file_path',
        'mime_type',
        'file_size',
        'description',
        'uploaded_by_user_id',
    ];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
