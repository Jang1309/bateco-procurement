<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserFunctionAccess extends Model
{
    protected $connection = 'procurement';

    protected $table = 'user_function_access';

    protected $fillable = [
        'user_id',
        'function_id',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'function_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function moduleFunction(): BelongsTo
    {
        return $this->belongsTo(ModuleFunction::class, 'function_id');
    }
}
