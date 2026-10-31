<?php

namespace App\Http\Requests\AccessControl;

use App\Http\Requests\ApiFormRequest;

class SyncJobPositionModulesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'min:1'],
            'job_position_id' => ['required', 'string', 'max:100'],
            'module_ids' => ['present', 'array'],
            'module_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'department_id' => __('validation.attr.access_control.department_id'),
            'job_position_id' => __('validation.attr.access_control.job_position_id'),
            'module_ids' => __('validation.attr.access_control.module_ids'),
            'module_ids.*' => __('validation.attr.access_control.module_ids'),
        ];
    }
}
