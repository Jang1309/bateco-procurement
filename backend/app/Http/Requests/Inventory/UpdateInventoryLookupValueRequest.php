<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\ApiFormRequest;
use App\Repositories\Inventory\InventoryCatalogRepository;

class UpdateInventoryLookupValueRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($id): void {
                    $current = app(InventoryCatalogRepository::class)->findLookupValue($id);
                    if (app(InventoryCatalogRepository::class)->lookupValueCodeExists((int) $current->lookup_type_id, trim((string) $value), $id)) {
                        $fail(__('api.inventory.lookup_code_exists'));
                    }
                },
            ],
            'name_vi' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'lookup_type_code' => __('validation.attr.inventory.lookup_type_code'),
            'code' => __('validation.attr.inventory.lookup_code'),
            'name_vi' => __('validation.attr.inventory.name_vi'),
            'name_en' => __('validation.attr.inventory.name_en'),
            'sort_order' => __('validation.attr.inventory.sort_order'),
            'is_active' => __('validation.attr.inventory.is_active'),
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => __('validation.attr.inventory.lookup_code_format'),
        ];
    }
}
