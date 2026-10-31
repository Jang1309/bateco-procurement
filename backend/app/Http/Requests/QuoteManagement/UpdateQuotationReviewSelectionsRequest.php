<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class UpdateQuotationReviewSelectionsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.quotation_review_item_id' => ['required', 'integer', 'min:1'],
            'items.*.selected_quotation_item_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
