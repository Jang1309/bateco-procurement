<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LookupService;
use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    public function __construct(
        private readonly LookupService $lookupService,
    ) {}

    public function productGroups(): JsonResponse
    {
        $items = $this->lookupService->productGroups();

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.item_groups_ok'),
            'data' => $items,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function manufacturers(): JsonResponse
    {
        $items = $this->lookupService->manufacturers();

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.manufacturers_ok'),
            'data' => $items,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function items(): JsonResponse
    {
        $q = request()->query('q');
        $page = max(1, (int) request()->query('page', 1));
        $perPage = max(1, min(100, (int) request()->query('per_page', 50)));
        $result = $this->lookupService->items(is_string($q) ? $q : null, $page, $perPage);

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.items_ok'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function products(): JsonResponse
    {
        $q = request()->query('q');
        $page = max(1, (int) request()->query('page', 1));
        $perPage = max(1, min(100, (int) request()->query('per_page', 50)));
        $result = $this->lookupService->products(is_string($q) ? $q : null, $page, $perPage);

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.products_ok'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function paymentTerms(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.payment_terms_ok'),
            'data' => $this->lookupService->paymentTerms(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function shipVia(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.ship_via_ok'),
            'data' => $this->lookupService->shipVia(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function freightTerms(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.freight_terms_ok'),
            'data' => $this->lookupService->freightTerms(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function fobPoint(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.fob_point_ok'),
            'data' => $this->lookupService->fobPoint(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function suppliers(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.supplier_users_ok'),
            'data' => $this->lookupService->supplierUsers(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function supplierCompanies(): JsonResponse
    {
        $q = request()->query('q');
        $page = max(1, (int) request()->query('page', 1));
        $perPage = max(1, min(100, (int) request()->query('per_page', 50)));
        $result = $this->lookupService->supplierCompanies(is_string($q) ? $q : null, $page, $perPage);

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.supplier_companies_ok'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /** Read from this app's Bravo: access-control validates org against it, not Auth's Bravo. */
    public function positions(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->lookupService->positions(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function departments(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->lookupService->departments(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function docStatuses(Request $request): JsonResponse
    {
        $language = (string) ($request->user()?->language ?? app()->getLocale() ?? 'vi');

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.doc_statuses_ok'),
            'data' => $this->lookupService->docStatuses($language),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function origins(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.origins_ok'),
            'data' => $this->lookupService->origins(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function currencies(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.currencies_ok'),
            'data' => $this->lookupService->currencies(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function taxes(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.taxes_ok'),
            'data' => $this->lookupService->taxes(app()->getLocale()),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function banks(Request $request): JsonResponse
    {
        $q = $request->query('q');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 50)));
        $result = $this->lookupService->banks(is_string($q) ? $q : null, $page, $perPage);

        return response()->json([
            'success' => true,
            'message' => __('api.lookup.banks_ok'),
            'data' => [
                'items' => $result['items'],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $result['total'],
                    'last_page' => $perPage > 0 ? (int) ceil($result['total'] / $perPage) : 1,
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function quotationReviewCriteria(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.lookup.quotation_review_criteria_ok'),
            'data' => app(QuotationReviewService::class)->listCriteria(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
