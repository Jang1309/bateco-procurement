<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatchRow extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'import_batch_id',
        'sheet_index',
        'sheet_name',
        'row_number',
        'row_type',
        'row_hash',
        'raw_data',
        'status',
    ];

    protected $casts = [
        'raw_data' => 'array',
    ];

    public function batch()
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function errors()
    {
        return $this->hasMany(ImportBatchError::class, 'import_batch_row_id');
    }

    public function goodsPurchaseValueStatement()
    {
        return $this->hasOne(GoodsPurchaseValueStatement::class, 'import_batch_row_id');
    }
}
