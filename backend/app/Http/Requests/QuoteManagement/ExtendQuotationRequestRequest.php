<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class ExtendQuotationRequestRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expired_date' => ['required', 'date', 'date_format:Y-m-d'],
        ];
    }
}
