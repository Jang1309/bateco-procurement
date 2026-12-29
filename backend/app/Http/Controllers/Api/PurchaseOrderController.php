<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestInquiryRequest;
use App\Http\Requests\StorePurchaseOrderRequest;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(
        private readonly PurchaseOrderService $service,
    ) {}

    public function index(RequestInquiryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $filters = $request->input('filters');

        $result = $this->service->list(
            page: $page,
            perPage: $perPage,
            filters: is_array($filters) ? $filters : [],
            search: $search,
            sort: $validated['sort'] ?? null,
            order: (string) ($validated['order'] ?? 'asc'),
            userLanguage: app()->getLocale(),
        );

        $from = $result['total'] > 0 ? ($page - 1) * $perPage + 1 : 0;

        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => (int) ceil($result['total'] / $perPage),
                    'from' => $from,
                    'to' => min($from + $perPage - 1, $result['total']),
                ],
            ],
        ], 200, [], self::JSON_FLAGS);
    }

    public function show(string $purchaseOrder): JsonResponse
    {
        $data = $this->service->show($purchaseOrder, app()->getLocale());

        if ($data === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.purchase_order.not_found'),
            ], 404, [], self::JSON_FLAGS);
        }

        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => $data,
        ], 200, [], self::JSON_FLAGS);
    }

    public function items(string $purchaseOrder): JsonResponse
    {
        $items = $this->service->items($purchaseOrder);

        if ($items === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.purchase_order.not_found'),
            ], 404, [], self::JSON_FLAGS);
        }

        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => [
                'items' => $items,
                'pagination' => ['total' => count($items)],
            ],
        ], 200, [], self::JSON_FLAGS);
    }

    public function createOptions(Request $request): JsonResponse
    {
        return $this->ok($this->service->createOptions((string) $request->user()->username, app()->getLocale()));
    }

    public function nextDocNo(Request $request): JsonResponse
    {
        $request->validate(['doc_date' => ['required', 'date_format:Y-m-d']]);

        return $this->ok(['doc_no' => $this->service->nextDocNo($request->query('doc_date'))]);
    }

    public function suppliers(Request $request): JsonResponse
    {
        return $this->ok($this->service->searchSuppliers(trim((string) $request->string('q'))));
    }

    public function projects(Request $request): JsonResponse
    {
        return $this->ok($this->service->searchProjects(trim((string) $request->string('q'))));
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $result = $this->service->store($request->validated(), (string) $request->user()->username);

        return response()->json([
            'success' => true,
            'message' => __('api.purchase_order.created', ['doc_no' => $result['doc_no']]),
            'data' => $result,
        ], 201, [], self::JSON_FLAGS);
    }

    /** @param  array<int|string, mixed>  $data */
    private function ok(array $data): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => $data,
        ], 200, [], self::JSON_FLAGS);
    }
}
