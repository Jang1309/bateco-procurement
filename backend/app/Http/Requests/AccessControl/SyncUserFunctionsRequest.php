<?php

namespace App\Http\Requests\AccessControl;

use App\Http\Requests\ApiFormRequest;
use App\Rules\AuthUserExistsRule;

class SyncUserFunctionsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1', new AuthUserExistsRule],
            'function_ids' => ['present', 'array'],
            'function_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'user_id' => __('validation.attr.access_control.user_id'),
            'function_ids' => __('validation.attr.access_control.function_ids'),
            'function_ids.*' => __('validation.attr.access_control.function_ids'),
        ];
    }
}
