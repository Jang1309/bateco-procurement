<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class AddRequestItemsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requests' => ['prohibited'],
            'code' => ['prohibited'],
            'status' => ['prohibited'],
            'created_by_user_id' => ['prohibited'],
            'person_in_charge_user_id' => ['prohibited'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.arr_row_id_pr' => ['required', 'array', 'min:1'],
            'items.*.arr_row_id_pr.*' => ['required', 'string', 'max:255'],
        ];
    }
}
