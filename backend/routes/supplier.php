<?php

/**
 * Supplier business routes — mount dưới /api và /mobile/api với middleware auth khác nhau.
 * Không gồm auth/gateway/SSO/system-admin.
 */

use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\GoodsPurchaseValueStatementController;
use App\Http\Controllers\Api\Inventory\InventoryCatalogController;
use App\Http\Controllers\Api\Inventory\InventoryInsightController;
use App\Http\Controllers\Api\Inventory\InventoryLineController;
use App\Http\Controllers\Api\Inventory\InventorySessionController;
use App\Http\Controllers\Api\Inventory\InventoryTransferController;
use App\Http\Controllers\Api\LookupController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\QuotationDocController;
use App\Http\Controllers\Api\QuotationReviewController;
use App\Http\Controllers\Api\QuoteManagementController;
use App\Http\Controllers\Api\RequestInquiryController;
use App\Http\Controllers\Api\SupplierController;
use Illuminate\Support\Facades\Route;

Route::get('suppliers/by-code/{companyCode}', [SupplierController::class, 'showByCompanyCode']);
Route::get('suppliers/{supplier}/employees', [SupplierController::class, 'employees'])->whereNumber('supplier');
Route::apiResource('suppliers', SupplierController::class)->whereNumber('supplier');

Route::prefix('lookup')->group(function () {
    Route::get('product-groups', [LookupController::class, 'productGroups']);
    Route::get('manufacturers', [LookupController::class, 'manufacturers']);
    Route::get('items', [LookupController::class, 'items']);
    Route::get('products', [LookupController::class, 'products']);
    Route::get('payment-terms', [LookupController::class, 'paymentTerms']);
    Route::get('ship-via', [LookupController::class, 'shipVia']);
    Route::get('freight-terms', [LookupController::class, 'freightTerms']);
    Route::get('fob-point', [LookupController::class, 'fobPoint']);
    Route::get('supplier-companies', [LookupController::class, 'supplierCompanies']);
    Route::get('suppliers', [LookupController::class, 'suppliers']);
    Route::get('doc-statuses', [LookupController::class, 'docStatuses']);
    Route::get('positions', [LookupController::class, 'positions']);
    Route::get('departments', [LookupController::class, 'departments']);
    Route::get('origins', [LookupController::class, 'origins']);
    Route::get('currencies', [LookupController::class, 'currencies']);
    Route::get('taxes', [LookupController::class, 'taxes']);
    Route::get('banks', [LookupController::class, 'banks']);
    Route::get('quotation-review-criteria', [LookupController::class, 'quotationReviewCriteria']);
});

Route::middleware(['supplier', 'app.bound:procurement'])->group(function () {
    Route::get('supplier/quotations', [QuoteManagementController::class, 'supplierList']);
    Route::get('supplier/quotations/{id}', [QuoteManagementController::class, 'supplierShow'])->whereNumber('id');
    Route::get('supplier/quotations/{id}/items', [QuoteManagementController::class, 'supplierQuotationItemsForReply'])->whereNumber('id');
    Route::get('supplier/quotations/{id}/template', [QuoteManagementController::class, 'supplierTemplate'])->whereNumber('id');
    Route::middleware('uploads.scan:xlsx')->post('supplier/quotations/{id}/template', [QuoteManagementController::class, 'supplierTemplateRead'])->whereNumber('id');
    Route::get('supplier/quotations/{id}/attachments', [QuoteManagementController::class, 'supplierAttachments'])->whereNumber('id');
    Route::middleware('uploads.scan:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx')->post('supplier/quotations/{id}/attachments', [QuoteManagementController::class, 'supplierStoreAttachment'])->whereNumber('id');
    Route::get('supplier/quotations/{id}/attachments/{attachmentId}', [QuoteManagementController::class, 'supplierDownloadAttachment'])->whereNumber(['id', 'attachmentId']);
    Route::delete('supplier/quotations/{id}/attachments/{attachmentId}', [QuoteManagementController::class, 'supplierDeleteAttachment'])->whereNumber(['id', 'attachmentId']);
    Route::put('supplier/quotations/{id}/respond', [QuoteManagementController::class, 'respond'])->whereNumber('id');
    Route::get('supplier/quotation-request/{id}/items', [QuoteManagementController::class, 'supplierQuotationItems'])->whereNumber('id');
});

Route::middleware(['internal'])->group(function () {
    Route::middleware(['app.bound:procurement'])->group(function () {
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW')->get('/purchase-goods-prices/list', [GoodsPurchaseValueStatementController::class, 'list']);
        Route::middleware(['internal.fn:PURCHASE_GOODS_PRICE,IMPORT', 'uploads.scan:xls,xlsx'])->post('/imports/purchase-goods-prices', [GoodsPurchaseValueStatementController::class, 'store']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW_IMPORT_STATUS')->get('/imports/{uuid}', [GoodsPurchaseValueStatementController::class, 'show']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW_IMPORT_ERRORS')->get('/imports/{uuid}/errors', [GoodsPurchaseValueStatementController::class, 'errors']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,DOWNLOAD_ORIGINAL')->get('/imports/{uuid}/file', [GoodsPurchaseValueStatementController::class, 'downloadOriginalFile']);

        Route::prefix('goods-requests')->group(function () {
            Route::middleware('internal.fn:REQUEST_INQUIRY,CREATE')->get('request-inquiry/next-doc-no', [RequestInquiryController::class, 'nextDocNo']);
            Route::middleware('internal.fn:REQUEST_INQUIRY,VIEW')->group(function () {
                Route::get('request-inquiry/{request_inquiry}/items', [RequestInquiryController::class, 'items']);
                Route::get('request-inquiry/items/{rowId}/supplier-quotes', [RequestInquiryController::class, 'itemSupplierQuotes']);
                Route::apiResource('request-inquiry', RequestInquiryController::class)->only(['index', 'show']);
            });
            Route::middleware('internal.fn:REQUEST_INQUIRY,CREATE')->post('request-inquiry', [RequestInquiryController::class, 'store']);

            foreach ([
                ['prefix' => 'purchase-request', 'module' => 'REQUEST_PURCHASE', 'type' => 'tt'],
                ['prefix' => 'purchase-request-exception', 'module' => 'REQUEST_PURCHASE_EXCEPTION', 'type' => 'nl'],
            ] as $prRoute) {
                Route::middleware('internal.fn:'.$prRoute['module'].',CREATE')
                    ->get($prRoute['prefix'].'/next-doc-no', [RequestInquiryController::class, 'nextDocNo'])
                    ->defaults('prType', $prRoute['type']);
                Route::middleware('internal.fn:'.$prRoute['module'].',VIEW')->group(function () use ($prRoute) {
                    Route::get($prRoute['prefix'].'/{request_inquiry}/items', [RequestInquiryController::class, 'items'])
                        ->defaults('prType', $prRoute['type']);
                    Route::get($prRoute['prefix'].'/items/{rowId}/supplier-quotes', [RequestInquiryController::class, 'itemSupplierQuotes']);
                    Route::get($prRoute['prefix'], [RequestInquiryController::class, 'index'])
                        ->defaults('prType', $prRoute['type']);
                    Route::get($prRoute['prefix'].'/{request_inquiry}', [RequestInquiryController::class, 'show'])
                        ->defaults('prType', $prRoute['type']);
                });
                Route::middleware('internal.fn:'.$prRoute['module'].',CREATE')
                    ->post($prRoute['prefix'], [RequestInquiryController::class, 'store'])
                    ->defaults('prType', $prRoute['type']);
            }
        });

        // Đứng trước nhóm VIEW để không bị purchase-orders/{purchaseOrder} bắt mất.
        Route::middleware('internal.fn:PURCHASE_ORDER,CREATE')->group(function () {
            Route::get('purchase-orders/create-options', [PurchaseOrderController::class, 'createOptions']);
            Route::get('purchase-orders/next-doc-no', [PurchaseOrderController::class, 'nextDocNo']);
            Route::get('purchase-orders/lookup/suppliers', [PurchaseOrderController::class, 'suppliers']);
            Route::get('purchase-orders/lookup/projects', [PurchaseOrderController::class, 'projects']);
            Route::post('purchase-orders', [PurchaseOrderController::class, 'store']);
        });

        Route::middleware('internal.fn:PURCHASE_ORDER,VIEW')->group(function () {
            Route::get('purchase-orders', [PurchaseOrderController::class, 'index']);
            Route::get('purchase-orders/{purchaseOrder}/items', [PurchaseOrderController::class, 'items']);
            Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
        });

        Route::middleware('internal.fn:CURRENCY,VIEW')->get('currencies', [CurrencyController::class, 'index']);
        Route::middleware('internal.fn:CURRENCY,VIEW')->get('currencies/{currency}', [CurrencyController::class, 'show']);
        Route::middleware('internal.fn:CURRENCY,CREATE')->post('currencies', [CurrencyController::class, 'store']);
        Route::middleware('internal.fn:CURRENCY,UPDATE')->put('currencies/{currency}', [CurrencyController::class, 'update']);
        Route::middleware('internal.fn:CURRENCY,UPDATE')->patch('currencies/{currency}', [CurrencyController::class, 'update']);
        Route::middleware('internal.fn:CURRENCY,DELETE')->delete('currencies/{currency}', [CurrencyController::class, 'destroy']);

        Route::prefix('quotation-request')->group(function () {
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('step-1', [QuoteManagementController::class, 'stepOne']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,CREATE')->post('step-2', [QuoteManagementController::class, 'stepTwo']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('list', [QuoteManagementController::class, 'index']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('edit/{id}', [QuoteManagementController::class, 'edit'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('edit/{id}/items', [QuoteManagementController::class, 'editItems'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('items/{itemId}/supplier-quotes', [QuoteManagementController::class, 'itemSupplierQuotes'])->whereNumber('itemId');
            Route::middleware('internal.fn:QUOTATION_REQUEST,VIEW')->get('edit/{id}/supplier-suggestions', [QuoteManagementController::class, 'supplierSuggestions'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,UPDATE')->put('update', [QuoteManagementController::class, 'update']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,DELETE_LINE')->delete('delete/items', [QuoteManagementController::class, 'deleteItems']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,DELETE_LINE')->delete('delete/{id}/item', [QuoteManagementController::class, 'deleteItem'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,ADD_LINE')->post('{id}/add-items', [QuoteManagementController::class, 'addItems'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,CANCEL')->put('cancel/{id}', [QuoteManagementController::class, 'cancel'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,SEND')->put('send/{id}', [QuoteManagementController::class, 'send'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,COMPLETE')->put('complete/{id}', [QuoteManagementController::class, 'complete'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,EXTEND')->put('extend/{id}', [QuoteManagementController::class, 'extend'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REQUEST,CANCEL_LINE')->put('items/cancel', [QuoteManagementController::class, 'cancelItems']);
            Route::middleware('internal.fn:QUOTATION_REQUEST,CANCEL_LINE')->put('items/{itemId}/cancel', [QuoteManagementController::class, 'cancelItem'])->whereNumber('itemId');
        });

        Route::prefix('quotations')->group(function () {
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('list', [QuoteManagementController::class, 'quotationList']);
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('{id}/items', [QuoteManagementController::class, 'quotationItems'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('{id}/template', [QuoteManagementController::class, 'quotationTemplate'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('{id}/attachments', [QuoteManagementController::class, 'quotationAttachments'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('{id}/attachments/{attachmentId}', [QuoteManagementController::class, 'quotationDownloadAttachment'])->whereNumber(['id', 'attachmentId']);
            Route::middleware('internal.fn:QUOTATION,CANCEL')->post('{id}/cancel', [QuoteManagementController::class, 'cancelQuotation'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,EXTEND')->put('{id}/extend', [QuoteManagementController::class, 'extendQuotation'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,RETURN')->put('{id}/return', [QuoteManagementController::class, 'returnQuotation'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,CANCEL_LINE')->put('{id}/items/cancel', [QuoteManagementController::class, 'cancelQuotationItems'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION,UPDATE')->put('{id}/items/{itemId}', [QuoteManagementController::class, 'updateQuotationItem'])->whereNumber('id')->whereNumber('itemId');
        });

        Route::prefix('quotation-doc')->group(function () {
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('list', [QuotationDocController::class, 'list']);
            Route::middleware('internal.fn:QUOTATION,VIEW')->get('{bizDocId}/items', [QuotationDocController::class, 'items']);
        });

        Route::prefix('quotation-review')->group(function () {
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('list', [QuotationReviewController::class, 'index']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('eligible-rfqs', [QuotationReviewController::class, 'eligibleRfqs']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,MANAGE_SKILL')->get('criteria/manage', [QuotationReviewController::class, 'listCriteriaManage']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,MANAGE_SKILL')->post('criteria', [QuotationReviewController::class, 'storeCriterion']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,MANAGE_SKILL')->put('criteria/{criterionId}', [QuotationReviewController::class, 'updateCriterion'])->whereNumber('criterionId');
            Route::middleware('internal.fn:QUOTATION_REVIEW,MANAGE_SKILL')->delete('criteria/{criterionId}', [QuotationReviewController::class, 'destroyCriterion'])->whereNumber('criterionId');
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('criteria', [QuotationReviewController::class, 'listCriteria']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('by-rfq/{quotationRequestId}', [QuotationReviewController::class, 'findByRfq'])->whereNumber('quotationRequestId');
            Route::middleware('internal.fn:QUOTATION_REVIEW,CREATE')->post('create-from-rfq', [QuotationReviewController::class, 'createFromRfq']);
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('items/{reviewItemId}/candidates', [QuotationReviewController::class, 'itemCandidates'])->whereNumber('reviewItemId');
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('items/{reviewItemId}/comparison', [QuotationReviewController::class, 'itemComparison'])->whereNumber('reviewItemId');
            Route::middleware('internal.fn:QUOTATION_REVIEW,VIEW')->get('{id}', [QuotationReviewController::class, 'show'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,RUN_EVALUATION')->post('{id}/evaluate', [QuotationReviewController::class, 'runEvaluation'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,UPDATE')->patch('{id}/selections', [QuotationReviewController::class, 'updateSelections'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,SUBMIT')->post('{id}/submit', [QuotationReviewController::class, 'submit'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,APPROVE')->post('{id}/approve', [QuotationReviewController::class, 'approve'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,REJECT')->post('{id}/reject', [QuotationReviewController::class, 'reject'])->whereNumber('id');
            Route::middleware('internal.fn:QUOTATION_REVIEW,CANCEL')->post('{id}/cancel', [QuotationReviewController::class, 'cancel'])->whereNumber('id');
        });

        Route::prefix('inventory')->group(function () {
            Route::get('warehouses', [InventoryCatalogController::class, 'warehouses']);
            Route::get('warehouses/{id}', [InventoryCatalogController::class, 'showWarehouse'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_CATALOG,CREATE')->post('warehouses', [InventoryCatalogController::class, 'storeWarehouse']);
            Route::middleware('internal.fn:INVENTORY_CATALOG,UPDATE')->put('warehouses/{id}', [InventoryCatalogController::class, 'updateWarehouse'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_CATALOG,DELETE')->delete('warehouses/{id}', [InventoryCatalogController::class, 'destroyWarehouse'])->whereNumber('id');

            Route::get('lookup-types', [InventoryCatalogController::class, 'lookupTypes']);
            Route::get('lookups', [InventoryCatalogController::class, 'lookupBatch']);
            Route::get('lookups/{typeCode}', [InventoryCatalogController::class, 'lookupValues']);
            Route::get('lookup-values/{id}', [InventoryCatalogController::class, 'showLookupValue'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_CATALOG,CREATE')->post('lookup-values', [InventoryCatalogController::class, 'storeLookupValue']);
            Route::middleware('internal.fn:INVENTORY_CATALOG,UPDATE')->put('lookup-values/{id}', [InventoryCatalogController::class, 'updateLookupValue'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_CATALOG,DELETE')->delete('lookup-values/{id}', [InventoryCatalogController::class, 'destroyLookupValue'])->whereNumber('id');

            Route::middleware('internal.fn:INVENTORY_DASHBOARD,VIEW')->get('dashboard/summary', [InventoryInsightController::class, 'summary']);
            Route::middleware('internal.fn:INVENTORY_REPORT,VIEW')->get('reports', [InventoryInsightController::class, 'index']);
            Route::middleware('internal.fn:INVENTORY_REPORT,EXPORT')->get('reports/export', [InventoryInsightController::class, 'export']);

            Route::middleware(['internal.fn:INVENTORY_SESSION,IMPORT', 'uploads.scan:xlsx'])->post('sessions/{id}/import/preview', [InventoryTransferController::class, 'previewItems'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,IMPORT')->post('sessions/{id}/import/confirm', [InventoryTransferController::class, 'confirmItems'])->whereNumber('id');
            Route::middleware(['internal.fn:INVENTORY_SESSION,IMPORT_BOOK_QUANTITY', 'uploads.scan:xlsx'])->post('sessions/{id}/book-quantities/import/preview', [InventoryTransferController::class, 'previewBook'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,IMPORT_BOOK_QUANTITY')->post('sessions/{id}/book-quantities/import/confirm', [InventoryTransferController::class, 'confirmBook'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW_IMPORT_STATUS')->get('imports/{uuid}', [InventoryTransferController::class, 'show'])->whereUuid('uuid');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW_IMPORT_ERRORS')->get('imports/{uuid}/errors', [InventoryTransferController::class, 'errors'])->whereUuid('uuid');
            Route::middleware('internal.fn:INVENTORY_SESSION,DOWNLOAD_ORIGINAL')->get('imports/{uuid}/original', [InventoryTransferController::class, 'original'])->whereUuid('uuid');
            Route::get('sessions/{id}/export/chemicals', [InventoryTransferController::class, 'exportChemicals'])->whereNumber('id');
            Route::get('sessions/{id}/export/equipment', [InventoryTransferController::class, 'exportEquipment'])->whereNumber('id');
            Route::get('sessions/{id}/export', [InventoryTransferController::class, 'export'])->whereNumber('id');

            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions', [InventorySessionController::class, 'index']);
            Route::middleware('internal.fn:INVENTORY_SESSION,CREATE')->post('sessions', [InventorySessionController::class, 'store']);
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/members', [InventorySessionController::class, 'members'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,MANAGE_MEMBERS')->put('sessions/{id}/members', [InventorySessionController::class, 'syncMembers'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/activity', [InventorySessionController::class, 'activity'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/activity-logs', [InventorySessionController::class, 'activityLogs'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/statistics', [InventoryInsightController::class, 'statistics'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,START')->post('sessions/{id}/start', [InventorySessionController::class, 'start'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,SUBMIT')->post('sessions/{id}/submit', [InventorySessionController::class, 'submit'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,COMPLETE')->post('sessions/{id}/complete', [InventorySessionController::class, 'complete'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,CANCEL')->post('sessions/{id}/cancel', [InventorySessionController::class, 'cancel'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/chemicals', [InventorySessionController::class, 'chemicals'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,ADD_LINE')->post('sessions/{id}/chemicals', [InventorySessionController::class, 'storeChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}/equipment', [InventorySessionController::class, 'equipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,ADD_LINE')->post('sessions/{id}/equipment', [InventorySessionController::class, 'storeEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW_BOOK_QUANTITY')->get('sessions/{id}/book-quantities', [InventorySessionController::class, 'bookQuantities'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{session}/images/{kind}/{item}/attachments/{attachment}', [InventoryTransferController::class, 'galleryFile'])->whereNumber('session')->whereNumber('item')->whereNumber('attachment')->where('kind', 'chemical|equipment');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{session}/images/{kind}/{item}', [InventoryTransferController::class, 'gallery'])->whereNumber('session')->whereNumber('item')->where('kind', 'chemical|equipment');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('sessions/{id}', [InventorySessionController::class, 'show'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,UPDATE')->put('sessions/{id}', [InventorySessionController::class, 'update'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,DELETE')->delete('sessions/{id}', [InventorySessionController::class, 'destroy'])->whereNumber('id');

            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('chemicals/{id}', [InventoryLineController::class, 'showChemical'])->whereNumber('id');
            Route::put('chemicals/{id}', [InventoryLineController::class, 'updateChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,DELETE_LINE')->delete('chemicals/{id}', [InventoryLineController::class, 'destroyChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,COUNT')->post('chemicals/{id}/count', [InventoryLineController::class, 'countChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,SUBMIT')->post('chemicals/{id}/submit', [InventoryLineController::class, 'submitChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,APPROVE')->post('chemicals/{id}/approve', [InventoryLineController::class, 'approveChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,REJECT')->post('chemicals/{id}/reject', [InventoryLineController::class, 'rejectChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,REJECT')->post('chemicals/{id}/request-recount', [InventoryLineController::class, 'requestRecountChemical'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,UPDATE_BOOK_QUANTITY')->patch('chemicals/{id}/book-quantity', [InventoryLineController::class, 'updateChemicalBook'])->whereNumber('id');

            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('equipment/{id}', [InventoryLineController::class, 'showEquipment'])->whereNumber('id');
            Route::put('equipment/{id}', [InventoryLineController::class, 'updateEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,DELETE_LINE')->delete('equipment/{id}', [InventoryLineController::class, 'destroyEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,COUNT')->post('equipment/{id}/count', [InventoryLineController::class, 'countEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,SUBMIT')->post('equipment/{id}/submit', [InventoryLineController::class, 'submitEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,APPROVE')->post('equipment/{id}/approve', [InventoryLineController::class, 'approveEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,REJECT')->post('equipment/{id}/reject', [InventoryLineController::class, 'rejectEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,REJECT')->post('equipment/{id}/request-recount', [InventoryLineController::class, 'requestRecountEquipment'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,UPDATE_BOOK_QUANTITY')->patch('equipment/{id}/book-quantity', [InventoryLineController::class, 'updateEquipmentBook'])->whereNumber('id');

            Route::middleware(['internal.fn:INVENTORY_SESSION,COUNT', 'uploads.scan:jpg,jpeg,png,webp'])->post('chemicals/{id}/attachments', [InventoryTransferController::class, 'storeChemicalPhoto'])->whereNumber('id');
            Route::middleware(['internal.fn:INVENTORY_SESSION,COUNT', 'uploads.scan:jpg,jpeg,png,webp'])->post('equipment/{id}/attachments', [InventoryTransferController::class, 'storeEquipmentPhoto'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,VIEW')->get('attachments/{id}/download', [InventoryTransferController::class, 'downloadPhoto'])->whereNumber('id');
            Route::middleware('internal.fn:INVENTORY_SESSION,COUNT')->delete('attachments/{id}', [InventoryTransferController::class, 'deletePhoto'])->whereNumber('id');
        });
    });
});
