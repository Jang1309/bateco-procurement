<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationReviewCandidate extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_review_candidates';

    protected $fillable = [
        'quotation_review_item_id',
        'quotation_item_id',
        'score',
        'rank',
        'evaluation_reason',
        'analysis',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'rank' => 'integer',
            'analysis' => 'array',
        ];
    }

    public function reviewItem(): BelongsTo
    {
        return $this->belongsTo(QuotationReviewItem::class, 'quotation_review_item_id', 'id');
    }

    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class, 'quotation_item_id', 'id');
    }
}
