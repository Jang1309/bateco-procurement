<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\ApiFormRequest;
use App\Repositories\Inventory\InventoryCatalogRepository;

class StoreInventoryWarehouseRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $code = trim((string) $value);
                    if ($code !== '' && app(InventoryCatalogRepository::class)->warehouseCodeExists($code)) {
                        $fail(__('api.inventory.warehouse_code_exists'));
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
