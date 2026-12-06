<?php

namespace App\Services\Inventory;

use App\Models\InventoryLookupValue;
use App\Models\InventoryWarehouse;
use App\Repositories\Inventory\InventoryCatalogRepository;

class InventoryCatalogService
{
    public function __construct(
        private readonly InventoryCatalogRepository $catalog,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|null, sort?: string, order?: string}  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listWarehouses(int $page, int $perPage, array $query, bool $includeInactive): array
    {
        return $this->catalog->warehouses($page, $perPage, $query, $includeInactive);
    }

    /**
     * @return array<string, mixed>
     */
    public function showWarehouse(int $id): array
    {
        $row = $this->catalog->findWarehouse($id);

        return [
            'id' => (int) $row->id,
            'code' => $row->code,
            'name' => $row->name,
            'address' => $row->address,
            'is_active' => (bool) $row->is_active,
        ];
    }

    /**
     * @param  array{code: string, name: string, address?: string|null, is_active?: bool}  $data
     * @return array<string, mixed>
     */
    public function createWarehouse(array $data): array
    {
        $row = InventoryWarehouse::query()->create([
            'code' => trim($data['code']),
            'name' => trim($data['name']),
            'address' => $this->nullableString($data['address'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return $this->showWarehouse((int) $row->id);
    }

    /**
     * @param  array{code?: string, name?: string, address?: string|null, is_active?: bool}  $data
     * @return array<string, mixed>
     */
    public function updateWarehouse(int $id, array $data): array
    {
        $row = $this->catalog->findWarehouse($id);
        $row->fill([
            'code' => array_key_exists('code', $data) ? trim((string) $data['code']) : $row->code,
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $row->name,
            'address' => array_key_exists('address', $data) ? $this->nullableString($data['address']) : $row->address,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $row->is_active,
        ]);
        $row->save();

        return $this->showWarehouse((int) $row->id);
    }

    /**
     * @return array{mode: string, id: int}
     */
    public function deleteWarehouse(int $id): array
    {
        $row = $this->catalog->findWarehouse($id);
        if ($this->catalog->warehouseInUse($id)) {
            $row->is_active = false;
            $row->save();

            return ['mode' => 'deactivated', 'id' => $id];
        }

        $row->delete();

        return ['mode' => 'deleted', 'id' => $id];
    }

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    public function listLookupTypes(): array
    {
        return $this->catalog->lookupTypes();
    }

    /**
     * @param  array{search?: string, is_active?: bool|null, sort?: string, order?: string}  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listLookupValues(string $typeCode, int $page, int $perPage, array $query, bool $includeInactive): array
    {
        return $this->catalog->lookupValues($typeCode, $page, $perPage, $query, $includeInactive);
    }

    /**
     * @return array<string, mixed>
     */
    public function showLookupValue(int $id): array
    {
        return $this->catalog->lookupPayload($this->catalog->findLookupValue($id));
    }

    /**
     * @param  array{lookup_type_code: string, code: string, name_vi: string, name_en?: string|null, sort_order?: int, is_active?: bool}  $data
     * @return array<string, mixed>
     */
    public function createLookupValue(array $data): array
    {
        $type = $this->catalog->findLookupTypeByCode($data['lookup_type_code']);
        $row = InventoryLookupValue::query()->create([
            'lookup_type_id' => $type->id,
            'code' => trim($data['code']),
            'name_vi' => trim($data['name_vi']),
            'name_en' => $this->nullableString($data['name_en'] ?? null),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return $this->catalog->lookupPayload($row);
    }

    /**
     * @param  array{code?: string, name_vi?: string, name_en?: string|null, sort_order?: int, is_active?: bool}  $data
     * @return array<string, mixed>
     */
    public function updateLookupValue(int $id, array $data): array
    {
        $row = $this->catalog->findLookupValue($id);
        $row->fill([
            'code' => array_key_exists('code', $data) ? trim((string) $data['code']) : $row->code,
            'name_vi' => array_key_exists('name_vi', $data) ? trim((string) $data['name_vi']) : $row->name_vi,
            'name_en' => array_key_exists('name_en', $data) ? $this->nullableString($data['name_en']) : $row->name_en,
            'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : $row->sort_order,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $row->is_active,
        ]);
        $row->save();

        return $this->catalog->lookupPayload($row->fresh() ?? $row);
    }

    /**
     * @return array{mode: string, id: int}
     */
    public function deleteLookupValue(int $id): array
    {
        $row = $this->catalog->findLookupValue($id);
        if ($this->catalog->lookupValueInUse($id)) {
            $row->is_active = false;
            $row->save();

            return ['mode' => 'deactivated', 'id' => $id];
        }

        $row->delete();

        return ['mode' => 'deleted', 'id' => $id];
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
