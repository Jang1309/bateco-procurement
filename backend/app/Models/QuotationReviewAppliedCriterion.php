<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationReviewAppliedCriterion extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_review_applied_criteria';

    protected $fillable = [
        'quotation_review_id',
        'criterion_id',
        'criterion_name',
        'criterion_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'criterion_snapshot' => 'array',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(QuotationReview::class, 'quotation_review_id', 'id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(QuotationReviewCriterion::class, 'criterion_id', 'id');
    }
}
