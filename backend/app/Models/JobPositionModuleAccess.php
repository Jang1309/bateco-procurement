<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobPositionModuleAccess extends Model
{
    protected $connection = 'procurement';

    protected $table = 'job_position_module_access';

    protected $fillable = [
        'department_id',
        'job_position_id',
        'module_id',
    ];

    protected $casts = [
        'department_id' => 'integer',
        'module_id' => 'integer',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }
}
