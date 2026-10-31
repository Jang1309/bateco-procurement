<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;

class StepTwoRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requests' => ['required', 'array', 'min:1'],
            'requests.*.code' => ['prohibited'],
            'requests.*.status' => ['prohibited'],
            'requests.*.created_by_user_id' => ['prohibited'],
            'requests.*.person_in_charge_user_id' => ['required', 'integer', 'exists:users,id'],
            'requests.*.items' => ['required', 'array', 'min:1'],
            'requests.*.items.*.arr_row_id_pr' => ['required', 'array', 'min:1'],
            'requests.*.items.*.arr_row_id_pr.*' => ['required', 'string', 'max:255'],
        ];
    }
}
