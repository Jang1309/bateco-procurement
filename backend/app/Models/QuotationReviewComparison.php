<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationReviewComparison extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_review_comparisons';

    protected $fillable = [
        'quotation_review_item_id',
        'compared_quotation_item_id',
        'comparison_details',
    ];

    protected function casts(): array
    {
        return [
            'comparison_details' => 'array',
        ];
    }

    public function reviewItem(): BelongsTo
    {
        return $this->belongsTo(QuotationReviewItem::class, 'quotation_review_item_id', 'id');
    }
}
