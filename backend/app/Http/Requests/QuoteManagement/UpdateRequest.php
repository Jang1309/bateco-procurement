<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;
use App\Models\QuotationRequest;
use App\Models\QuotationRequestItem;
use App\Rules\AuthUserExistsRule;
use Illuminate\Validation\Rule;

class UpdateRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id'                         => ['required', 'integer', Rule::exists(QuotationRequest::class, 'id')],
            'expired_date'               => ['sometimes', 'date', 'date_format:Y-m-d'],
            'person_in_charge_user_id'   => ['sometimes', 'integer', new AuthUserExistsRule],
            'quotations'                           => ['sometimes', 'array'],
            'quotations.*.company_code'     => ['required', 'string', 'max:100'],
            'quotations.*.status'                  => ['sometimes', 'string', 'in:draft,pending_response,pending_evaluation,completed,cancelled'],
            'quotations.*.items'                   => ['required', 'array', 'min:1'],
            'quotations.*.items.*.quotation_request_item_id' => ['required', 'integer', Rule::exists(QuotationRequestItem::class, 'id')],
            'status'                     => ['prohibited'],
            'updated_at'                 => ['prohibited'],
            'created_at'                 => ['prohibited'],
        ];
    }
}
