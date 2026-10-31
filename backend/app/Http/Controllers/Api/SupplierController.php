<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierIndexRequest;
use App\Http\Requests\SupplierUpdateRequest;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use App\Services\SupplierAccessService;
use App\Services\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $supplierService,
        private readonly InternalAuthorizationService $authorization,
        private readonly SupplierAccessService $supplierAccess,
    ) {}

    public function index(SupplierIndexRequest $request): JsonResponse
    {
        $this->assertCanViewSupplierCatalog($request->user());
        $p = $this->parsePagination($request->validated());

        $result = $this->supplierService->list(
            page: $p['page'],
            perPage: $p['perPage'],
            filters: $p['filters'],
            search: $p['search'],
            sort: $p['sort'],
            order: $p['order'],
        );

        return $this->paginatedResponse($result, $p['page'], $p['perPage'], __('api.supplier.ok'));
    }

    public function show(Request $request, int $supplier): JsonResponse
    {
        $this->assertCanViewSupplier($request->user(), $supplier);
        $supplierRow = $this->supplierService->findById($supplier);
        if ($supplierRow === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.supplier.not_found'),
                'data' => null,
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json([
            'success' => true,
            'message' => __('api.supplier.show_ok'),
            'data' => ['supplier' => $supplierRow],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function showByCompanyCode(Request $request, string $companyCode): JsonResponse
    {
        $supplierRow = $this->supplierService->findById(companyCode: $companyCode);
        if ($supplierRow === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.supplier.not_found'),
                'data' => null,
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        $this->assertCanViewSupplier($request->user(), (int) ($supplierRow['id'] ?? $supplierRow['customer_id'] ?? 0));

        return response()->json([
            'success' => true,
            'message' => __('api.supplier.show_ok'),
            'data' => ['supplier' => $supplierRow],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function employees(SupplierIndexRequest $request, int $supplier): JsonResponse
    {
        $this->assertCanViewSupplier($request->user(), $supplier);
        $p = $this->parsePagination($request->validated());

        $result = $this->supplierService->listEmployees(
            supplierId: $supplier,
            page: $p['page'],
            perPage: $p['perPage'],
            filters: $p['filters'],
            search: $p['search'],
            sort: $p['sort'],
            order: $p['order'],
        );

        return $this->paginatedResponse($result, $p['page'], $p['perPage'], __('api.supplier.ok'));
    }

    public function store(): JsonResponse
    {
        return $this->readOnlyResponse();
    }

    public function update(SupplierUpdateRequest $request, int $supplier): JsonResponse
    {
        $this->assertCanUpdateSupplier($request, $supplier);

        $updated = $this->supplierService->updateById($supplier, $request->validated());
        if ($updated === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.supplier.not_found'),
                'data' => null,
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json([
            'success' => true,
            'message' => __('api.supplier.update_ok'),
            'data' => ['supplier' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function destroy(int $supplier): JsonResponse
    {
        return $this->readOnlyResponse();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{page: int, perPage: int, search: ?string, sort: ?string, order: string, filters: array<string, mixed>}
     */
    private function parsePagination(array $validated): array
    {
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];

        return compact('page', 'perPage', 'search', 'sort', 'order', 'filters');
    }

    /**
     * @param  array{items: list<array<string, mixed>>, total: int}  $result
     */
    private function paginatedResponse(array $result, int $page, int $perPage, string $message): JsonResponse
    {
        $from = $result['total'] > 0 ? ($page - 1) * $perPage + 1 : 0;
        $to = min($from + $perPage - 1, $result['total']);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                    'from' => $from,
                    'to' => $to,
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function readOnlyResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __('api.supplier.read_only'),
            'data' => null,
        ], 405, [], JSON_UNESCAPED_UNICODE);
    }

    private function assertCanViewSupplierCatalog(?User $actor): void
    {
        if ($actor instanceof User && $actor->isInternalLike()) {
            $this->authorization->authorize($actor, config('auth.authz.MODULE_SUPPLIER'), config('auth.authz.FN_VIEW'));

            return;
        }

        abort(403, __('api.exceptions.forbidden'));
    }

    private function assertCanViewSupplier(?User $actor, int $supplierId): void
    {
        if (! $actor instanceof User) {
            abort(403, __('api.exceptions.forbidden'));
        }

        if ($actor->isInternalLike()) {
            $this->authorization->authorize($actor, config('auth.authz.MODULE_SUPPLIER'), config('auth.authz.FN_VIEW'));

            return;
        }

        $this->supplierAccess->authorizeCustomer($actor, $supplierId);
    }

    private function assertCanUpdateSupplier(Request $request, int $supplierId): void
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(403, __('api.exceptions.forbidden'));
        }

        if ($actor->isInternalLike()) {
            $this->authorization->authorize($actor, config('auth.authz.MODULE_SUPPLIER'), config('auth.authz.FN_UPDATE'));

            return;
        }

        $this->supplierAccess->authorizeCustomer($actor, $supplierId);
    }
}
