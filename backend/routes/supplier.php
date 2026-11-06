<?php

/**
 * Supplier business routes — mount dưới /api và /mobile/api với middleware auth khác nhau.
 * Không gồm auth/gateway/SSO/system-admin.
 */

use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\GoodsPurchaseValueStatementController;
use App\Http\Controllers\Api\LookupController;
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
    Route::put('supplier/quotations/{id}/respond', [QuoteManagementController::class, 'respond'])->whereNumber('id');
    Route::get('supplier/quotation-request/{id}/items', [QuoteManagementController::class, 'supplierQuotationItems'])->whereNumber('id');
});

Route::middleware(['internal'])->group(function () {
    Route::middleware(['app.bound:procurement'])->group(function () {
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW')->get('/purchase-goods-prices/list', [GoodsPurchaseValueStatementController::class, 'list']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,IMPORT')->post('/imports/purchase-goods-prices', [GoodsPurchaseValueStatementController::class, 'store']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW_IMPORT_STATUS')->get('/imports/{uuid}', [GoodsPurchaseValueStatementController::class, 'show']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,VIEW_IMPORT_ERRORS')->get('/imports/{uuid}/errors', [GoodsPurchaseValueStatementController::class, 'errors']);
        Route::middleware('internal.fn:PURCHASE_GOODS_PRICE,DOWNLOAD_ORIGINAL')->get('/imports/{uuid}/file', [GoodsPurchaseValueStatementController::class, 'downloadOriginalFile']);

        Route::prefix('goods-requests')->group(function () {
            Route::middleware('internal.fn:REQUEST_INQUIRY,CREATE')->get('request-inquiry/next-doc-no', [RequestInquiryController::class, 'nextDocNo']);
            Route::middleware('internal.fn:REQUEST_INQUIRY,VIEW')->group(function () {
                Route::get('request-inquiry/{request_inquiry}/items', [RequestInquiryController::class, 'items']);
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
    });
});
