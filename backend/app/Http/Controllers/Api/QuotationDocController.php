<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteManagement\ListRequest;
use App\Services\QuoteManagement\QuotationDocService;
use Illuminate\Http\JsonResponse;

class QuotationDocController extends Controller
{
    public function __construct(
        private readonly QuotationDocService $quotationDocService,
    ) {}

    public function list(ListRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];

        $result = $this->quotationDocService->listAllQuotations(
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search,
            sort: $sort,
            order: $order,
            userLanguage: (string) ($request->user()?->language ?? 'vi'),
        );

        return $this->paginatedResponse($result, $validated, __('api.supplier_portal.quotations_ok'));
    }

    public function items(ListRequest $request, string $bizDocId): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationDocService->listQuotationItems($bizDocId, $validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_request.quotation_items_ok'));
    }

    /**
     * @param  array{items: list<array<string, mixed>>, total: int}  $result
     * @param  array<string, mixed>  $validated
     */
    private function paginatedResponse(array $result, array $validated, string $message): JsonResponse
    {
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $from = $result['total'] > 0 ? ($page - 1) * $perPage + 1 : 0;
        $to = min($from + $perPage - 1, $result['total']);

        $data = [
            'items' => $result['items'],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
                'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                'from' => $from,
                'to' => $to,
            ],
        ];

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
