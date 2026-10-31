<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationReviewItem extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_review_items';

    protected $fillable = [
        'quotation_review_id',
        'quotation_request_item_id',
        'recommended_quotation_item_id',
        'recommendation_reason',
        'selected_quotation_item_id',
    ];

    public function review(): BelongsTo
    {
        return $this->belongsTo(QuotationReview::class, 'quotation_review_id', 'id');
    }

    public function quotationRequestItem(): BelongsTo
    {
        return $this->belongsTo(QuotationRequestItem::class, 'quotation_request_item_id', 'id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(QuotationReviewCandidate::class, 'quotation_review_item_id', 'id');
    }

    public function comparisons(): HasMany
    {
        return $this->hasMany(QuotationReviewComparison::class, 'quotation_review_item_id', 'id');
    }
}
