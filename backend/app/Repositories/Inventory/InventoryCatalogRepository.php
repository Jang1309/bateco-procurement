<?php

namespace App\Repositories\Inventory;

use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupType;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventoryWarehouse;
use Illuminate\Database\Eloquent\Builder;

class InventoryCatalogRepository
{
    /**
     * @param  array{search?: string, is_active?: bool|null, sort?: string, order?: string}  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function warehouses(int $page, int $perPage, array $query, bool $includeInactive): array
    {
        $builder = InventoryWarehouse::query();
        $this->applyActive($builder, $query['is_active'] ?? null, $includeInactive);
        $search = $this->like($query['search'] ?? '');
        if ($search !== '') {
            $builder->where(function (Builder $inner) use ($search): void {
                $inner->where('code', 'like', $search)
                    ->orWhere('name', 'like', $search)
                    ->orWhere('address', 'like', $search);
            });
        }
        $this->applyGridFilters($builder, $query['filters'] ?? [], ['code', 'name', 'address'], []);

        $sort = in_array($query['sort'] ?? '', ['code', 'name', 'is_active', 'created_at'], true)
            ? (string) $query['sort']
            : 'code';
        $order = ($query['order'] ?? '') === 'desc' ? 'desc' : 'asc';

        $total = (clone $builder)->count();
        $items = $builder
            ->orderBy($sort, $order)
            ->forPage($page, $perPage)
            ->get(['id', 'code', 'name', 'address', 'is_active'])
            ->map(fn (InventoryWarehouse $row) => [
                'id' => (int) $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'address' => $row->address,
                'is_active' => (bool) $row->is_active,
            ])
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function findWarehouse(int $id): InventoryWarehouse
    {
        return InventoryWarehouse::query()->findOrFail($id);
    }

    public function warehouseCodeExists(string $code, ?int $ignoreId = null): bool
    {
        return InventoryWarehouse::query()
            ->where('code', $code)
            ->when($ignoreId, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function warehouseInUse(int $id): bool
    {
        return InventorySession::query()->where('warehouse_id', $id)->exists();
    }

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    public function lookupTypes(): array
    {
        return InventoryLookupType::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (InventoryLookupType $row) => [
                'id' => (int) $row->id,
                'code' => $row->code,
                'name' => $row->name,
            ])
            ->all();
    }

    public function findLookupTypeByCode(string $code): InventoryLookupType
    {
        return InventoryLookupType::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array{search?: string, is_active?: bool|null, sort?: string, order?: string}  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function lookupValues(string $typeCode, int $page, int $perPage, array $query, bool $includeInactive): array
    {
        $type = $this->findLookupTypeByCode($typeCode);
        $builder = InventoryLookupValue::query()->where('lookup_type_id', $type->id);
        $this->applyActive($builder, $query['is_active'] ?? null, $includeInactive);
        $search = $this->like($query['search'] ?? '');
        if ($search !== '') {
            $builder->where(function (Builder $inner) use ($search): void {
                $inner->where('code', 'like', $search)
                    ->orWhere('name_vi', 'like', $search)
                    ->orWhere('name_en', 'like', $search);
            });
        }
        $this->applyGridFilters($builder, $query['filters'] ?? [], ['code', 'name_vi', 'name_en'], ['sort_order']);

        $sort = in_array($query['sort'] ?? '', ['code', 'name_vi', 'name_en', 'sort_order', 'is_active'], true)
            ? (string) $query['sort']
            : 'sort_order';
        $order = ($query['order'] ?? '') === 'desc' ? 'desc' : 'asc';

        $total = (clone $builder)->count();
        $items = $builder
            ->orderBy($sort, $order)
            ->orderBy('code')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (InventoryLookupValue $row) => $this->lookupPayload($row))
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function findLookupValue(int $id): InventoryLookupValue
    {
        return InventoryLookupValue::query()->findOrFail($id);
    }

    public function lookupValueCodeExists(int $typeId, string $code, ?int $ignoreId = null): bool
    {
        return InventoryLookupValue::query()
            ->where('lookup_type_id', $typeId)
            ->where('code', $code)
            ->when($ignoreId, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function lookupValueInUse(int $id): bool
    {
        $chemical = [
            'unit_id', 'packaging_status_id', 'label_status_id', 'appearance_status_id', 'proposed_action_id',
        ];
        foreach ($chemical as $column) {
            if (InventoryChemicalItem::query()->where($column, $id)->exists()) {
                return true;
            }
        }

        $equipment = [
            'category_id', 'unit_id', 'usage_status_id', 'packaging_status_id',
            'appearance_status_id', 'completeness_status_id', 'proposed_action_id',
        ];
        foreach ($equipment as $column) {
            if (InventoryEquipmentItem::query()->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function lookupPayload(InventoryLookupValue $row): array
    {
        return [
            'id' => (int) $row->id,
            'lookup_type_id' => (int) $row->lookup_type_id,
            'code' => $row->code,
            'name_vi' => $row->name_vi,
            'name_en' => $row->name_en,
            'name' => $row->name,
            'sort_order' => (int) $row->sort_order,
            'is_active' => (bool) $row->is_active,
        ];
    }

    private function applyActive(Builder $builder, ?bool $isActive, bool $includeInactive): void
    {
        if ($isActive !== null) {
            $builder->where('is_active', $isActive);

            return;
        }

        if (! $includeInactive) {
            $builder->where('is_active', true);
        }
    }

    /**
     * AG Grid column filters. Unknown columns and filter types are ignored.
     * The page sends is_active as a set of '1'/'0' because the grid shows labels.
     *
     * @param  list<string>  $textColumns
     * @param  list<string>  $numberColumns
     */
    private function applyGridFilters(Builder $builder, mixed $filters, array $textColumns, array $numberColumns): void
    {
        if (! is_array($filters)) {
            return;
        }
        foreach ($filters as $column => $model) {
            $column = (string) $column;
            if (! is_array($model)) {
                continue;
            }
            $kind = $model['filterType'] ?? null;
            if ($kind === 'text' && in_array($column, $textColumns, true)) {
                $value = trim((string) ($model['filter'] ?? ''));
                $type = (string) ($model['type'] ?? 'contains');
                if ($value === '' || mb_strlen($value) > 200) {
                    continue;
                }
                match ($type) {
                    'equals' => $builder->where($column, $value),
                    'contains' => $builder->where($column, 'like', $this->like($value)),
                    default => null,
                };
            } elseif ($kind === 'number' && in_array($column, $numberColumns, true)) {
                $from = is_numeric($model['filter'] ?? null) ? (int) $model['filter'] : null;
                $to = is_numeric($model['filterTo'] ?? null) ? (int) $model['filterTo'] : null;
                if ($from === null) {
                    continue;
                }
                match ((string) ($model['type'] ?? '')) {
                    'equals' => $builder->where($column, $from),
                    'lessThan' => $builder->where($column, '<', $from),
                    'greaterThan' => $builder->where($column, '>', $from),
                    'inRange' => $to === null ? null : $builder->whereBetween($column, [min($from, $to), max($from, $to)]),
                    default => null,
                };
            } elseif ($kind === 'set' && $column === 'is_active' && is_array($model['values'] ?? null)) {
                $values = array_values(array_intersect(['1', '0'], array_map('strval', $model['values'])));
                if ($values === []) {
                    $builder->whereRaw('1 = 0');
                } elseif (count($values) === 1) {
                    $builder->where('is_active', $values[0] === '1');
                }
            }
        }
    }

    private function like(string $search): string
    {
        $search = trim($search);
        if ($search === '') {
            return '';
        }

        // '[' first, otherwise the brackets added for '%' and '_' get escaped again.
        $escaped = str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $search);

        return '%'.$escaped.'%';
    }
}
