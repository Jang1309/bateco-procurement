<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteManagement\AddRequestItemsRequest;
use App\Http\Requests\QuoteManagement\CancelItemsRequest;
use App\Http\Requests\QuoteManagement\CancelReasonRequest;
use App\Http\Requests\QuoteManagement\DeleteRequestItemsRequest;
use App\Http\Requests\QuoteManagement\ExtendQuotationRequestRequest;
use App\Http\Requests\QuoteManagement\ListRequest;
use App\Http\Requests\QuoteManagement\RespondToQuotationRequest;
use App\Http\Requests\QuoteManagement\ReturnQuotationRequest;
use App\Http\Requests\QuoteManagement\StepOneRequest;
use App\Http\Requests\QuoteManagement\StepTwoRequest;
use App\Http\Requests\QuoteManagement\UpdateQuotationItemRequest;
use App\Http\Requests\QuoteManagement\UpdateRequest;
use App\Services\QuoteManagement\QuotationAttachmentService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationReviewService;
use App\Services\QuoteManagement\QuotationService;
use App\Services\QuoteManagement\QuotationTemplateService;
use App\Services\QuoteManagement\SupplierSuggestionService;
use App\Services\SupplierAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteManagementController extends Controller
{
    public function __construct(
        private readonly QuotationRequestService $quotationRequestService,
        private readonly QuotationService $quotationService,
        private readonly SupplierAccessService $supplierAccess,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationRequestService->list($validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_request.list_ok'));
    }

    public function stepOne(StepOneRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationRequestService->listStepOneSource($validated);

        return $this->paginatedResponse($result, $validated, __('api.common.data_ok'));
    }

    public function stepTwo(StepTwoRequest $request): JsonResponse
    {
        $authUserId = (int) $request->user()->id;
        $requests = $request->validated('requests');
        $quotationRequests = $this->quotationRequestService->createManyFromRequests($requests, $authUserId);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.create_ok'),
            'data' => $quotationRequests,
        ], 201, [], JSON_UNESCAPED_UNICODE);
    }

    public function edit(int $id): JsonResponse
    {
        $data = $this->quotationRequestService->editData($id);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.edit_data_ok'),
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function itemSupplierQuotes(QuotationReviewService $reviewService, int $itemId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => $reviewService->supplierQuotesForRequestItem($itemId),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function editItems(ListRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationRequestService->listEditItems($id, $validated);

        return $this->paginatedResponse($result, $validated, __('api.common.data_ok'));
    }

    public function supplierSuggestions(Request $request, SupplierSuggestionService $suggestions, int $id): JsonResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'string', 'max:20000', 'regex:/^\d+(,\d+)*$/'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $suggestions->suggest(
                $request->user(),
                $id,
                // shortcut: first 200 lines only, raise if people bulk-assign more at once.
                array_map('intval', array_slice(explode(',', $validated['item_ids']), 0, 200))
            ),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function update(UpdateRequest $request): JsonResponse
    {
        $data = $this->quotationRequestService->updateOne($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.update_ok'),
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function deleteItem(int $id): JsonResponse
    {
        $deleted = $this->quotationRequestService->deleteItemsByIds([$id]);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.line_deleted'),
            'data' => ['deleted_count' => $deleted],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function deleteItems(DeleteRequestItemsRequest $request): JsonResponse
    {
        $itemIds = array_map(static fn ($id) => (int) $id, $request->validated('item_ids'));
        $deleted = $this->quotationRequestService->deleteItemsByIds($itemIds);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.line_deleted'),
            'data' => ['deleted_count' => $deleted],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function addItems(AddRequestItemsRequest $request, int $id): JsonResponse
    {
        $items = $request->validated('items');
        $added = $this->quotationRequestService->addItemsToRequest($id, $items);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.add_items_ok'),
            'data' => ['added_count' => $added],
        ], 201, [], JSON_UNESCAPED_UNICODE);
    }

    public function cancel(CancelReasonRequest $request, int $id): JsonResponse
    {
        $updated = $this->quotationRequestService->cancelById($id, (string) $request->validated('cancel_reason'));

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.single_cancel_ok'),
            'data' => ['updated_count' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $updated = $this->quotationRequestService->sendById($id, (int) $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.send_ok'),
            'data' => ['updated_count' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $forceReason = $request->input('force_complete_reason');
        $this->quotationRequestService->completeRequestById(
            $id,
            is_string($forceReason) ? $forceReason : null,
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.complete_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function extend(ExtendQuotationRequestRequest $request, int $id): JsonResponse
    {
        $this->quotationRequestService->extendRequestDeadline($id, (string) $request->validated('expired_date'));

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.extend_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function cancelItem(CancelReasonRequest $request, int $itemId): JsonResponse
    {
        $updated = $this->quotationRequestService->cancelRequestItemsByIds(
            [$itemId],
            (string) $request->validated('cancel_reason'),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.line_cancel_ok'),
            'data' => ['updated_count' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function cancelItems(CancelItemsRequest $request): JsonResponse
    {
        $itemIds = array_map(static fn ($id) => (int) $id, $request->validated('item_ids'));
        $updated = $this->quotationRequestService->cancelRequestItemsByIds(
            $itemIds,
            (string) $request->validated('cancel_reason'),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.line_cancel_ok'),
            'data' => ['updated_count' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function returnQuotation(ReturnQuotationRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();
        $items = is_array($validated['items'] ?? null) ? $validated['items'] : [];

        $this->quotationService->returnQuotationToSupplier(
            $id,
            $items,
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.return_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function cancelQuotation(CancelReasonRequest $request, int $id): JsonResponse
    {
        $this->quotationService->cancelQuotationById(
            $id,
            (string) $request->validated('cancel_reason'),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.quotation_cancel_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function cancelQuotationItems(CancelItemsRequest $request, int $id): JsonResponse
    {
        $itemIds = array_map(static fn ($itemId) => (int) $itemId, $request->validated('item_ids'));
        $updated = $this->quotationService->cancelQuotationItemsByIds(
            $id,
            $itemIds,
            (string) $request->validated('cancel_reason'),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.quotation_item_line_cancel_ok'),
            'data' => ['updated_count' => $updated],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function extendQuotation(ExtendQuotationRequestRequest $request, int $id): JsonResponse
    {
        $this->quotationService->extendQuotationDeadline($id, (string) $request->validated('expired_date'));

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.quotation_extend_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function updateQuotationItem(UpdateQuotationItemRequest $request, int $id, int $itemId): JsonResponse
    {
        $data = $this->quotationService->updateQuotationItem(
            $id,
            $itemId,
            $request->exists('item_code') ? (string) $request->validated('item_code') : null,
            $request->exists('estimated_quotation_date')
                ? (string) ($request->validated('estimated_quotation_date') ?? '')
                : null,
        );

        return response()->json([
            'success' => true,
            'message' => __('api.quotation_request.quotation_item_updated'),
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function quotationList(ListRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];
        $status = ($validated['status'] ?? null) && $validated['status'] !== 'all' ? (string) $validated['status'] : null;
        $requestId = isset($validated['quotation_request_id']) ? (int) $validated['quotation_request_id'] : null;
        if ($requestId !== null && $requestId < 1) {
            $requestId = null;
        }

        $result = $this->quotationService->listAllQuotations(
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search,
            sort: $sort,
            order: $order,
            status: $status,
            quotationRequestId: $requestId,
        );

        return $this->paginatedResponse($result, $validated, __('api.supplier_portal.quotations_ok'));
    }

    public function quotationItems(ListRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->quotationService->listQuotationItems($id, $validated);

        return $this->paginatedResponse($result, $validated, __('api.quotation_request.quotation_items_ok'));
    }

    public function supplierQuotationItemsForReply(ListRequest $request, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);
        $validated = $request->validated();
        $result = $this->quotationService->listQuotationItemsForReply($id, $customerId, $validated);

        return $this->paginatedResponse($result, $validated, __('api.supplier_portal.items_ok'));
    }

    public function supplierTemplate(Request $request, QuotationTemplateService $templates, int $id): StreamedResponse
    {
        return $templates->downloadForSupplier($id, $this->abortUnlessSupplierCustomer($request), $this->templateLocale($request));
    }

    public function supplierTemplateRead(Request $request, QuotationTemplateService $templates, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);
        $request->validate(['file' => ['required', 'file', 'max:10240']]);

        return response()->json([
            'success' => true,
            'message' => __('api.quote_template.read_ok'),
            'data' => $templates->read($request->file('file'), $id, $customerId),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function quotationTemplate(Request $request, QuotationTemplateService $templates, int $id): StreamedResponse
    {
        return $templates->downloadForInternal($request->user(), $id, $this->templateLocale($request));
    }

    private function templateLocale(Request $request): ?string
    {
        $locale = $request->query('lang');

        return in_array($locale, ['vi', 'en'], true) ? $locale : null;
    }

    public function supplierAttachments(Request $request, QuotationAttachmentService $attachments, int $id): JsonResponse
    {
        return $this->attachmentsResponse($attachments->listForSupplier($id, $this->abortUnlessSupplierCustomer($request)));
    }

    public function supplierStoreAttachment(Request $request, QuotationAttachmentService $attachments, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);
        $request->validate(['file' => ['required', 'file', 'max:'.QuotationAttachmentService::MAX_KILOBYTES]]);

        return response()->json([
            'success' => true,
            'message' => __('api.quote_attachment.stored'),
            'data' => $attachments->store($request->file('file'), $id, $customerId, (int) $request->user()->id),
        ], 201, [], JSON_UNESCAPED_UNICODE);
    }

    public function supplierDownloadAttachment(Request $request, QuotationAttachmentService $attachments, int $id, int $attachmentId): StreamedResponse
    {
        return $attachments->downloadForSupplier($attachmentId, $id, $this->abortUnlessSupplierCustomer($request));
    }

    public function supplierDeleteAttachment(Request $request, QuotationAttachmentService $attachments, int $id, int $attachmentId): JsonResponse
    {
        $attachments->delete($attachmentId, $id, $this->abortUnlessSupplierCustomer($request));

        return response()->json(['success' => true, 'message' => __('api.quote_attachment.deleted')], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function quotationAttachments(Request $request, QuotationAttachmentService $attachments, int $id): JsonResponse
    {
        return $this->attachmentsResponse($attachments->listForInternal($request->user(), $id));
    }

    public function quotationDownloadAttachment(Request $request, QuotationAttachmentService $attachments, int $id, int $attachmentId): StreamedResponse
    {
        return $attachments->downloadForInternal($request->user(), $attachmentId, $id);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function attachmentsResponse(array $items): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.common.data_ok'),
            'data' => $items,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function respond(RespondToQuotationRequest $request, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);

        $this->quotationService->respondToQuotation(
            $id,
            $customerId,
            $request->validatedItems(),
            (int) $request->user()->id,
            strtoupper(trim((string) $request->validated('currency_code'))),
            $request->validatedCurrencyRate(),
            $request->validatedHeader(),
        );

        return response()->json([
            'success' => true,
            'message' => __('api.supplier_portal.respond_ok'),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function supplierQuotationItems(ListRequest $request, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);
        $validated = $request->validated();
        $result = $this->quotationService->listSupplierQuotationItems($id, $customerId, $validated);

        return $this->paginatedResponse($result, $validated, __('api.common.data_ok'));
    }

    public function supplierList(ListRequest $request): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);
        $validated = $request->validated();
        $page = max(1, (int) ($validated['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($validated['per_page'] ?? 50)));
        $search = ($s = trim((string) ($validated['search'] ?? ''))) !== '' ? $s : null;
        $sort = isset($validated['sort']) ? (string) $validated['sort'] : null;
        $order = in_array($validated['order'] ?? null, ['asc', 'desc'], true) ? (string) $validated['order'] : 'asc';
        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : [];
        $status = ($validated['status'] ?? null) && $validated['status'] !== 'all' ? (string) $validated['status'] : null;

        $result = $this->quotationService->listForSupplier(
            customerId: $customerId,
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search,
            sort: $sort,
            order: $order,
            status: $status,
            responderUserId: null,
            includeAssignmentMeta: false,
        );

        return $this->paginatedResponse($result, $validated, __('api.supplier_portal.quotations_ok'));
    }

    public function supplierShow(Request $request, int $id): JsonResponse
    {
        $customerId = $this->abortUnlessSupplierCustomer($request);

        $row = $this->quotationService->findForSupplier($id, $customerId, null);
        abort_if($row === null, 404, __('api.supplier_portal.quotation_not_found'));

        return response()->json([
            'success' => true,
            'message' => __('api.supplier_portal.quotation_ok'),
            'data' => $row,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    private function abortUnlessSupplierCustomer(Request $request): int
    {
        return $this->supplierAccess->requireCustomerId($request->user());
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

        if (isset($result['meta']) && is_array($result['meta'])) {
            $data['meta'] = $result['meta'];
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
