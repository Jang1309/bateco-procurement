<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class CreateQuotationReviewFromRfqRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quotation_request_id' => ['required', 'integer', 'min:1'],
            'criteria_ids' => ['required', 'array', 'min:1'],
            'criteria_ids.*' => ['required', 'integer', 'min:1'],
            'run_evaluation' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'criteria_ids' => __('validation.attr.quotation_review.criteria_ids'),
        ];
    }
}
