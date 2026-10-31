<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationReview extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_reviews';

    protected $fillable = [
        'code',
        'quotation_request_id',
        'biz_doc_id_qc',
        'submission_generation',
        'qc_content_snapshot',
        'status_id',
        'created_by_user_id',
        'ai_summary',
        'rejection_reason',
        'cancel_reason',
    ];

    protected $casts = [
        'qc_content_snapshot' => 'array',
        'submission_generation' => 'integer',
    ];

    public function quotationRequest(): BelongsTo
    {
        return $this->belongsTo(QuotationRequest::class, 'quotation_request_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationReviewItem::class, 'quotation_review_id', 'id');
    }

    public function appliedCriteria(): HasMany
    {
        return $this->hasMany(QuotationReviewAppliedCriterion::class, 'quotation_review_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(QuotationStatus::class, 'status_id', 'id');
    }
}
