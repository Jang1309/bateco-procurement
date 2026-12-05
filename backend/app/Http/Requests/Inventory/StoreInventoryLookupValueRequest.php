<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\ApiFormRequest;
use App\Models\InventoryLookupType;
use App\Repositories\Inventory\InventoryCatalogRepository;

class StoreInventoryLookupValueRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lookup_type_code' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $exists = InventoryLookupType::query()->where('code', trim((string) $value))->exists();
                    if (! $exists) {
                        $fail(__('api.inventory.lookup_type_not_found'));
                    }
                },
            ],
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $type = InventoryLookupType::query()->where('code', trim((string) $this->input('lookup_type_code')))->first();
                    if ($type && app(InventoryCatalogRepository::class)->lookupValueCodeExists((int) $type->id, trim((string) $value))) {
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
}
