<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class ListRequest extends ApiFormRequest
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
            'status' => ['sometimes', 'nullable', 'in:all,draft,pending_response,pending_evaluation,returned,completed,cancelled,pending_approval,approved,rejected'],
            'quotation_request_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'filters' => ['sometimes', 'array'],
            'assigned' => ['sometimes', 'nullable', 'in:all,yes,no'],
            'assigned_item_ids' => ['sometimes', 'nullable', 'string', 'max:20000', 'regex:/^[0-9,]*$/'],
        ];
    }
}
