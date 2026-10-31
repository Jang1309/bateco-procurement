<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class DeleteRequestItemsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'item_ids' => __('validation.attr.quotation_request.item_ids'),
            'item_ids.*' => __('validation.attr.quotation_request.item_id'),
        ];
    }
}
