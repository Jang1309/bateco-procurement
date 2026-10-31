<?php

namespace App\Http\Requests\Currency;

use App\Http\Requests\ApiFormRequest;

class CurrencyIndexRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'order' => ['sometimes', 'nullable', 'in:asc,desc'],
            'filters' => ['sometimes', 'nullable'],
        ];
    }
}
