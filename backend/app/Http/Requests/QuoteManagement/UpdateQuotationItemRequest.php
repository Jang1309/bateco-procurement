<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;
use Illuminate\Contracts\Validation\Validator;

class UpdateQuotationItemRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_code' => ['sometimes', 'required', 'string', 'max:100'],
            // null chỉ hợp lệ ở draft (service reject sau khi gửi).
            'estimated_quotation_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->exists('item_code') && ! $this->exists('estimated_quotation_date')) {
                $validator->errors()->add(
                    'item_code',
                    __('validation.fields.quotation_request.quotation_item_update_fields_required')
                );
            }
        });
    }
}
