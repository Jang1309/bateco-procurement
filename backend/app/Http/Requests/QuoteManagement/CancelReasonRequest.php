<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class CancelReasonRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cancel_reason' => ['required', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'cancel_reason' => __('validation.attr.quotation_request.cancel_reason'),
        ];
    }
}
