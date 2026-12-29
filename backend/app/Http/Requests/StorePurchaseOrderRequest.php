<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Độ dài tối đa theo đúng cột trên Bravo (B30BizDoc, B30BizDocDetailPO, B30BizDocPayment). */
class StorePurchaseOrderRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // "Lưu tạm" cho phép bỏ trống dự án và ngày giao; đơn hoàn thiện trên Bravo luôn có đủ hai cột này.
        $requiredWhenFinal = Rule::requiredIf(! $this->boolean('draft'));
        $customer = fn (): Exists => Rule::exists('bravo.B20Customer', 'Id')->where('IsGroup', 0)->where('IsActive', 1);
        $class = fn (string $parent): Exists => Rule::exists('bravo.B20Class', 'Code')->where('ParentCode', $parent)->where('IsActive', 1);

        return [
            'draft' => ['required', 'boolean'],
            'doc_no' => ['nullable', 'string', 'max:32'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'currency_code' => ['required', 'string', Rule::exists('bravo.B20Currency', 'Code')->where('IsGroup', 0)->where('IsActive', 1)],
            'exchange_rate' => ['required', 'numeric', 'decimal:0,5', 'gt:0', 'max:999999999'],
            'order_type_id' => ['required', 'integer', Rule::exists('bravo.B20OrderType', 'Id')->where('IsActive', 1)],
            'customer_id' => ['required', 'integer', $customer()],
            'address' => ['nullable', 'string', 'max:192'],
            'description' => ['nullable', 'string', 'max:254'],
            'payment_terms_code' => ['nullable', 'string', $class('PAYMENT_TERMS')],
            'ship_via_code' => ['nullable', 'string', $class('SHIP_VIA')],
            'freight_terms_code' => ['nullable', 'string', $class('FREIGHT_TERMS')],
            'fob_point_code' => ['nullable', 'string', $class('FOB_POINT')],
            'delivery_location' => ['nullable', 'string', 'max:96'],
            'link_file' => ['nullable', 'string', 'max:1000'],
            'purchase_type' => ['required', 'string', $class('TransType_PO')],
            'internal_unit_id' => ['nullable', 'required_if:purchase_type,1', 'integer', $customer()],
            'handover_date' => ['nullable', 'date_format:Y-m-d'],
            'closed' => ['sometimes', 'boolean'],

            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.item_id' => ['required', 'integer', 'min:1'],
            'items.*.item_name' => ['nullable', 'string', 'max:254'],
            'items.*.unit' => ['required', 'string', 'max:8'],
            'items.*.specifications' => ['nullable', 'string', 'max:3000'],
            'items.*.estimated_time_delivery' => ['nullable', $requiredWhenFinal, 'date_format:Y-m-d'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,5', 'min:0', 'max:999999999999'],
            'items.*.tax_code' => ['nullable', 'string'],
            'items.*.product_id' => ['nullable', $requiredWhenFinal, 'integer', 'min:1'],
            'items.*.remark' => ['nullable', 'string', 'max:1000'],

            'payments' => ['sometimes', 'array', 'max:50'],
            'payments.*.description' => ['required', 'string', 'max:64'],
            'payments.*.payment_percent' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'payments.*.estimated_payment_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return __('validation.attr.purchase_order');
    }
}
