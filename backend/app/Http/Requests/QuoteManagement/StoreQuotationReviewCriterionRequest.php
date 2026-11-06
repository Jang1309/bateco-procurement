<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;
use App\Models\QuotationReviewCriterion;
use Illuminate\Validation\Rule;

class StoreQuotationReviewCriterionRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(QuotationReviewCriterion::class, 'name'),
            ],
            'prompt' => ['required', 'string', 'max:10000'],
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
