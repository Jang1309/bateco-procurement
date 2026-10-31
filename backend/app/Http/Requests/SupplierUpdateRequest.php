<?php

namespace App\Http\Requests;

class SupplierUpdateRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code'                    => ['sometimes', 'required', 'string', 'max:50'],
            'name'                    => ['sometimes', 'required', 'string', 'max:255'],
            'name2'                   => ['sometimes', 'nullable', 'string', 'max:255'],
            'short_name'              => ['sometimes', 'nullable', 'string', 'max:100'],
            'tax_reg_no'              => ['sometimes', 'nullable', 'string', 'max:100'],
            'address'                 => ['sometimes', 'nullable', 'string', 'max:2000'],
            'billing_address'         => ['sometimes', 'nullable', 'string', 'max:2000'],
            'representative_name'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'representative_tel'      => ['sometimes', 'nullable', 'string', 'max:50'],
            'tel'                     => ['sometimes', 'nullable', 'string', 'max:50'],
            'representative_email'    => ['sometimes', 'nullable', 'string', 'max:255', 'email:filter,rfc'],
            'fax'                     => ['sometimes', 'nullable', 'string', 'max:50'],
            'birthday'                => ['sometimes', 'nullable', 'date'],
            'bank_account_no'         => ['sometimes', 'nullable', 'string', 'max:100'],
            'bank_id'                 => ['sometimes', 'nullable', 'integer', 'min:1'],
            'bank_name'               => ['sometimes', 'nullable', 'string', 'max:255'],
            'territory_code'          => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }
}
