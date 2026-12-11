<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\InventoryCatalogIndexRequest;
use App\Http\Requests\Inventory\StoreInventoryLookupValueRequest;
use App\Http\Requests\Inventory\StoreInventoryWarehouseRequest;
use App\Http\Requests\Inventory\UpdateInventoryLookupValueRequest;
use App\Http\Requests\Inventory\UpdateInventoryWarehouseRequest;
use App\Models\User;
use App\Services\Inventory\InventoryAccessService;
use App\Services\Inventory\InventoryCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryCatalogController extends Controller
{
    public function __construct(
        private readonly InventoryCatalogService $catalog,
        private readonly InventoryAccessService $access,
    ) {}

    public function warehouses(InventoryCatalogIndexRequest $request): JsonResponse
    {
        $user = $this->user();
        $this->access->assertCanReadWarehouses($user);
        $query = $request->validated();
        $includeInactive = (bool) ($query['include_inactive'] ?? false) && $this->access->canManageCatalog($user);

        return $this->page(
            __('api.inventory.warehouse_list'),
            $this->catalog->listWarehouses($this->pageNumber($query), $this->perPage($query), $query, $includeInactive),
            $this->pageNumber($query),
            $this->perPage($query),
        );
    }

    public function showWarehouse(int $id): JsonResponse
    {
        $this->access->assertCanReadWarehouses($this->user());

        return $this->ok(__('api.inventory.warehouse_show'), $this->catalog->showWarehouse($id));
    }

    public function storeWarehouse(StoreInventoryWarehouseRequest $request): JsonResponse
    {
        return $this->ok(__('api.inventory.warehouse_created'), $this->catalog->createWarehouse($request->validated()), 201);
    }

    public function updateWarehouse(UpdateInventoryWarehouseRequest $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.warehouse_updated'), $this->catalog->updateWarehouse($id, $request->validated()));
    }

    public function destroyWarehouse(int $id): JsonResponse
    {
        $result = $this->catalog->deleteWarehouse($id);

        return $this->ok(
            $result['mode'] === 'deactivated'
                ? __('api.inventory.warehouse_deactivated')
                : __('api.inventory.warehouse_deleted'),
            $result,
        );
    }

    public function lookupTypes(): JsonResponse
    {
        $this->access->assertCanReadLookups($this->user());

        return $this->ok(__('api.inventory.lookup_type_list'), $this->catalog->listLookupTypes());
    }

    public function lookupValues(InventoryCatalogIndexRequest $request, string $typeCode): JsonResponse
    {
        $user = $this->user();
        $this->access->assertCanReadLookups($user);
        $query = $request->validated();
        $includeInactive = (bool) ($query['include_inactive'] ?? false) && $this->access->canManageCatalog($user);

        return $this->page(
            __('api.inventory.lookup_list'),
            $this->catalog->listLookupValues($typeCode, $this->pageNumber($query), $this->perPage($query), $query, $includeInactive),
            $this->pageNumber($query),
            $this->perPage($query),
        );
    }

    /**
     * Giá trị đang dùng của nhiều nhóm danh mục trong một request (form kiểm kê cần 9 nhóm).
     * Cùng quyền và cùng dữ liệu như lookups/{typeCode} với page=1, per_page=200.
     */
    public function lookupBatch(Request $request): JsonResponse
    {
        $this->access->assertCanReadLookups($this->user());
        $data = $request->validate([
            'types' => ['required', 'string', 'max:500'],
        ]);
        $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['types'])))));
        abort_if($codes === [] || count($codes) > 20, 422, __('api.exceptions.validation_payload'));
        $result = [];
        foreach ($codes as $code) {
            $result[$code] = $this->catalog->listLookupValues($code, 1, 200, [], false)['items'];
        }

        return $this->ok(__('api.inventory.lookup_list'), $result);
    }

    public function showLookupValue(int $id): JsonResponse
    {
        $this->access->assertCanReadLookups($this->user());

        return $this->ok(__('api.inventory.lookup_show'), $this->catalog->showLookupValue($id));
    }

    public function storeLookupValue(StoreInventoryLookupValueRequest $request): JsonResponse
    {
        return $this->ok(__('api.inventory.lookup_created'), $this->catalog->createLookupValue($request->validated()), 201);
    }

    public function updateLookupValue(UpdateInventoryLookupValueRequest $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.lookup_updated'), $this->catalog->updateLookupValue($id, $request->validated()));
    }

    public function destroyLookupValue(int $id): JsonResponse
    {
        $result = $this->catalog->deleteLookupValue($id);

        return $this->ok(
            $result['mode'] === 'deactivated'
                ? __('api.inventory.lookup_deactivated')
                : __('api.inventory.lookup_deleted'),
            $result,
        );
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        abort_if($user === null, 401);

        return $user;
    }

    /**
     * @param  array{page?: int, per_page?: int}  $query
     */
    private function pageNumber(array $query): int
    {
        return max(1, (int) ($query['page'] ?? 1));
    }

    /**
     * @param  array{per_page?: int}  $query
     */
    private function perPage(array $query): int
    {
        return max(1, min(200, (int) ($query['per_page'] ?? 50)));
    }

    /**
     * @param  array{items: list<array<string, mixed>>, total: int}  $result
     */
    private function page(string $message, array $result, int $page, int $perPage): JsonResponse
    {
        $lastPage = $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1;

        return $this->ok($message, [
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, $lastPage),
            ],
        ]);
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }
}
