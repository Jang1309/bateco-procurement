<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatchError extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'import_batch_id',
        'import_batch_row_id',
        'row_number',
        'attribute',
        'column_name',
        'error_code',
        'severity',
        'message',
        'value',
    ];

    public function batch()
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function row()
    {
        return $this->belongsTo(ImportBatchRow::class, 'import_batch_row_id');
    }
}
