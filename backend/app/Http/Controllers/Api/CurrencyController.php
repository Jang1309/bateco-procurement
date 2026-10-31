<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Currency\CurrencyIndexRequest;
use App\Http\Requests\Currency\StoreCurrencyRequest;
use App\Http\Requests\Currency\UpdateCurrencyRequest;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;

class CurrencyController extends Controller
{
    public function __construct(
        private readonly CurrencyService $currencyService
    ) {}

    public function index(CurrencyIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = trim((string) ($validated['search'] ?? ''));
        $sort = trim((string) ($validated['sort'] ?? ''));
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];

        $result = $this->currencyService->list($page, $perPage, $search, $sort, $order, $filters);
        $total = $result['total'];
        $lastPage = $perPage > 0 ? (int) ceil($total / $perPage) : 1;

        return response()->json([
            'success' => true,
            'message' => __('api.currency.list'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'total' => $total,
                    'per_page' => $perPage,
                    'current_page' => $page,
                    'last_page' => max(1, $lastPage),
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function show(int $currency): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.currency.show'),
            'data' => $this->currencyService->find($currency),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.currency.created'),
            'data' => $this->currencyService->create($request->validated()),
        ], 201, [], JSON_UNESCAPED_UNICODE);
    }

    public function update(UpdateCurrencyRequest $request, int $currency): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.currency.updated'),
            'data' => $this->currencyService->update($currency, $request->validated()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function destroy(int $currency): JsonResponse
    {
        $this->currencyService->delete($currency);

        return response()->json([
            'success' => true,
            'message' => __('api.currency.deleted'),
            'data' => null,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
