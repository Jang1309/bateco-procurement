<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteDeadlineChange extends Model
{
    protected $connection = 'procurement';

    public $timestamps = false;

    protected $table = 'quote_deadline_changes';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'field',
        'old_value',
        'new_value',
        'actor_user_id',
        'reason',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
