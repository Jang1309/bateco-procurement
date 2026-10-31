<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuotationReviewCriterion extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_review_criteria';

    protected $fillable = [
        'name',
        'prompt',
    ];
}
