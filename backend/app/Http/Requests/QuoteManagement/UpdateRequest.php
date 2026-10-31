<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class UpdateRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id'                         => ['required', 'integer', 'exists:quotation_requests,id'],
            'expired_date'               => ['sometimes', 'date', 'date_format:Y-m-d'],
            'person_in_charge_user_id'   => ['sometimes', 'integer', 'exists:users,id'],
            'quotations'                           => ['sometimes', 'array'],
            'quotations.*.company_code'     => ['required', 'string', 'max:100'],
            'quotations.*.status'                  => ['sometimes', 'string', 'in:draft,pending_response,pending_evaluation,completed,cancelled'],
            'quotations.*.items'                   => ['required', 'array', 'min:1'],
            'quotations.*.items.*.quotation_request_item_id' => ['required', 'integer', 'exists:quotation_request_items,id'],
            'status'                     => ['prohibited'],
            'updated_at'                 => ['prohibited'],
            'created_at'                 => ['prohibited'],
        ];
    }
}
