<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestInquiryRequest;
use App\Http\Requests\StoreRequestInquiryRequest;
use App\Services\PrDocumentService;
use App\Services\QuoteManagement\QuotationReviewService;
use App\Support\PrDocumentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RequestInquiryController extends Controller
{
    public function __construct(
        private readonly PrDocumentService $prDocumentService,
    ) {}

    public function itemSupplierQuotes(QuotationReviewService $reviewService, string $rowId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => $reviewService->supplierQuotesForPrRow($rowId),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function index(RequestInquiryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $type = $this->resolveType($request);

        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = $request->input('filters');
        if (! is_array($filters)) {
            $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];
        }

        $result = $this->prDocumentService->list(
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search,
            sort: $sort,
            order: $order,
            userLanguage: app()->getLocale(),
            type: $type,
        );

        $from = $result['total'] > 0 ? ($page - 1) * $perPage + 1 : 0;
        $to = min($from + $perPage - 1, $result['total']);

        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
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

    public function show(string $request_inquiry, RequestInquiryRequest $request): JsonResponse
    {
        $result = $this->prDocumentService->show(
            $request_inquiry,
            app()->getLocale(),
            $this->resolveType($request),
        );

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.request_inquiry.not_found'),
            ], 404, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return response()->json([
            'success' => true,
            'message' => __('api.request_inquiry.show_ok'),
            'data' => $result,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function store(StoreRequestInquiryRequest $request): JsonResponse
    {
        $result = $this->prDocumentService->store(
            $request->validated(),
            app()->getLocale(),
            $this->resolveType($request),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.request_inquiry.created'),
            'data' => $result,
        ], 201, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function nextDocNo(Request $request): JsonResponse
    {
        $docDate = $request->query('doc_date');
        $docNo = $this->prDocumentService->nextDocNo(
            is_string($docDate) ? $docDate : null,
        );

        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => ['doc_no' => $docNo],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function items(string $request_inquiry, RequestInquiryRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = $request->input('filters');
        if (! is_array($filters)) {
            $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];
        }

        $result = $this->prDocumentService->listItems(
            bizDocKey: $request_inquiry,
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search,
            sort: $sort,
            order: $order,
            userLanguage: app()->getLocale(),
        );

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => __('api.request_inquiry.not_found'),
            ], 404, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $from = $result['total'] > 0 ? ($page - 1) * $perPage + 1 : 0;
        $to = min($from + $perPage - 1, $result['total']);

        return response()->json([
            'success' => true,
            'message' => __('api.request_inquiry.items_ok'),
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

    private function resolveType(Request $request): PrDocumentType
    {
        $raw = strtolower(trim((string) ($request->route('prType')
            ?? $request->query('pr_type')
            ?? $request->input('pr_type')
            ?? 'hh')));

        return PrDocumentType::tryFrom($raw) ?? PrDocumentType::Inquiry;
    }
}
