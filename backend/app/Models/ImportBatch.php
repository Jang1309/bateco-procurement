<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'uuid',
        'user_id',
        'import_type',
        'original_file_name',
        'disk',
        'file_path',
        'file_size',
        'file_hash',
        'detected_format',
        'status',
        'total_rows',
        'processed_rows',
        'success_rows',
        'failed_rows',
        'skipped_rows',
        'chunk_size',
        'options',
        'error_message',
        'queued_at',
        'started_at',
        'finished_at',
        'inventory_session_id',
    ];

    protected $casts = [
        'options' => 'array',
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    protected $appends = [
        'progress_percent',
    ];

    public function getProgressPercentAttribute(): float
    {
        if ((int) $this->total_rows <= 0) {
            return 0;
        }

        return round(((int) $this->processed_rows / (int) $this->total_rows) * 100, 2);
    }

    public function rows()
    {
        return $this->hasMany(ImportBatchRow::class);
    }

    public function errors()
    {
        return $this->hasMany(ImportBatchError::class);
    }

    public function goodsPurchaseValueStatements()
    {
        return $this->hasMany(GoodsPurchaseValueStatement::class, 'import_batch_id');
    }
}
