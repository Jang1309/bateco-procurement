<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class StepOneRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page'                => ['sometimes', 'integer', 'min:1'],
            'per_page'            => ['sometimes', 'integer', 'min:1', 'max:200'],
            'item_group_codes'    => ['sometimes', 'array'],
            'item_group_codes.*'  => ['string'],
            'manufacturer_codes'  => ['sometimes', 'array'],
            'manufacturer_codes.*'=> ['string'],
            'filters'             => ['sometimes', 'array'],
            'start_date'          => ['required', 'date_format:Y-m-d'],
            'end_date'            => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'sort'                => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'order'               => ['sometimes', 'nullable', 'in:asc,desc'],
        ];
    }
}
