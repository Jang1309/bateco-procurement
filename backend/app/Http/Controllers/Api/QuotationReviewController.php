<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteManagement\CancelReasonRequest;
use App\Http\Requests\QuoteManagement\CreateQuotationReviewFromRfqRequest;
use App\Http\Requests\QuoteManagement\ListRequest;
use App\Http\Requests\QuoteManagement\RejectQuotationReviewRequest;
use App\Http\Requests\QuoteManagement\StoreQuotationReviewCriterionRequest;
use App\Http\Requests\QuoteManagement\SubmitQuotationReviewRequest;
use App\Http\Requests\QuoteManagement\UpdateQuotationReviewCriterionRequest;
use App\Http\Requests\QuoteManagement\UpdateQuotationReviewSelectionsRequest;
use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuotationReviewController extends Controller
{
    public function __construct(
        private readonly QuotationReviewService $quotationReviewService,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        $validated = $request->validated();
        if (($validated['status'] ?? null) === 'all') {
            unset($validated['status']);
        }
        $result = $this->quotationReviewService->list($validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_review.list_ok'));
    }

    public function eligibleRfqs(ListRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationReviewService->listEligibleRfqs($validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_review.eligible_rfqs_ok'));
    }

    public function listCriteria(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.criteria_ok'),
            'data' => $this->quotationReviewService->listCriteria(is_string($search) ? $search : null),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function listCriteriaManage(Request $request): JsonResponse
    {
        $search = $request->query('search');

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.criteria_manage_ok'),
            'data' => $this->quotationReviewService->listCriteriaForManage(is_string($search) ? $search : null),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function storeCriterion(StoreQuotationReviewCriterionRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.criterion_create_ok'),
            'data' => $this->quotationReviewService->createCriterion($request->validated()),
        ], 201, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function updateCriterion(UpdateQuotationReviewCriterionRequest $request, int $criterionId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.criterion_update_ok'),
            'data' => $this->quotationReviewService->updateCriterion($criterionId, $request->validated()),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function destroyCriterion(int $criterionId): JsonResponse
    {
        $this->quotationReviewService->deleteCriterion($criterionId);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.criterion_delete_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function createFromRfq(CreateQuotationReviewFromRfqRequest $request): JsonResponse
    {
        $data = $this->quotationReviewService->create(
            $request->validated(),
            (int) $request->user()->id,
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.create_ok'),
            'data' => $data,
        ], 201, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function findByRfq(int $quotationRequestId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.show_ok'),
            'data' => $this->quotationReviewService->findActiveByRfq($quotationRequestId),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function itemCandidates(ListRequest $request, int $reviewItemId): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationReviewService->listCandidatesForItem($reviewItemId, $validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_review.candidates_ok'));
    }

    public function itemComparison(int $reviewItemId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.candidates_ok'),
            'data' => $this->quotationReviewService->buildComparisonMatrixForItem($reviewItemId),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.show_ok'),
            'data' => $this->quotationReviewService->detail($id),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function runEvaluation(int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.evaluate_ok'),
            'data' => $this->quotationReviewService->runEvaluation($id),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function updateSelections(UpdateQuotationReviewSelectionsRequest $request, int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.update_ok'),
            'data' => $this->quotationReviewService->updateSelections($id, $request->validated('items')),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function submit(SubmitQuotationReviewRequest $request, int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.submit_ok'),
            'data' => $this->quotationReviewService->submit(
                $id,
                (string) $request->validated('description', ''),
                $request->validated('items'),
            ),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function approve(int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.approve_ok'),
            'data' => $this->quotationReviewService->approve($id),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function reject(RejectQuotationReviewRequest $request, int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.reject_ok'),
            'data' => $this->quotationReviewService->reject($id, (string) $request->validated('rejection_reason')),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function cancel(CancelReasonRequest $request, int $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.quotation_review.cancel_ok'),
            'data' => $this->quotationReviewService->cancel($id, (string) $request->validated('cancel_reason')),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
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
}
