<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;
use App\Models\QuotationReviewCriterion;
use Illuminate\Validation\Rule;

class UpdateQuotationReviewCriterionRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $criterionId = (int) $this->route('criterionId');

        return [
            'name' => [
                'sometimes',
                'string',
                'max:255',
                Rule::unique(QuotationReviewCriterion::class, 'name')->ignore($criterionId),
            ],
            'prompt' => ['sometimes', 'string', 'max:10000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => __('validation.attr.quotation_review.criterion_name'),
            'prompt' => __('validation.attr.quotation_review.criterion_prompt'),
        ];
    }
}
