<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\ApiFormRequest;
use App\Repositories\Inventory\InventoryCatalogRepository;

class UpdateInventoryWarehouseRequest extends ApiFormRequest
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
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($id): void {
                    $code = trim((string) $value);
                    if ($code !== '' && app(InventoryCatalogRepository::class)->warehouseCodeExists($code, $id)) {
                        $fail(__('api.inventory.warehouse_code_exists'));
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => __('validation.attr.inventory.warehouse_code'),
            'name' => __('validation.attr.inventory.warehouse_name'),
            'address' => __('validation.attr.inventory.address'),
            'is_active' => __('validation.attr.inventory.is_active'),
        ];
    }
}
