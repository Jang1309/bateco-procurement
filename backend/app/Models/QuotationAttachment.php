<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuotationAttachment extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'quotation_id',
        'original_name',
        'file_path',
        'file_size',
        'uploaded_by_user_id',
    ];
}
