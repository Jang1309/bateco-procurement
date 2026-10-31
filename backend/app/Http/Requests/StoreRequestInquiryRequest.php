<?php

namespace App\Http\Requests;

class StoreRequestInquiryRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'doc_no' => ['nullable', 'string', 'max:50'],
            'doc_date' => ['required', 'date'],
            'doc_status' => ['required', 'integer', 'min:0'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
            'dept_id' => ['required', 'integer', 'min:1'],
            'pur_employee_id' => ['required', 'integer', 'min:1'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'pur_hh' => ['sometimes', 'boolean'],
            'pur_tt' => ['sometimes', 'boolean'],
            'pur_nl' => ['sometimes', 'boolean'],
            'address' => ['nullable', 'string', 'max:500'],
            'port_of_loading' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.specifications' => ['nullable', 'string', 'max:1000'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity9' => ['required', 'numeric', 'gt:0'],
            'items.*.estimated_quotation_date' => ['nullable', 'date'],
            'items.*.estimated_time_delivery' => ['nullable', 'date'],
            'items.*.remark' => ['nullable', 'string', 'max:1000'],
            'items.*.current_quantity' => ['nullable', 'numeric'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $docNo = $this->input('doc_no');
        if (is_string($docNo)) {
            $this->merge(['doc_no' => trim($docNo)]);
        }

        $this->merge([
            'pur_hh' => $this->boolean('pur_hh'),
            'pur_tt' => $this->boolean('pur_tt'),
            'pur_nl' => $this->boolean('pur_nl'),
        ]);
    }

    public function attributes(): array
    {
        return [
            'doc_no' => __('validation.attr.request_inquiry.doc_no'),
            'doc_date' => __('validation.attr.request_inquiry.doc_date'),
            'doc_status' => __('validation.attr.request_inquiry.doc_status'),
            'customer_id' => __('validation.attr.request_inquiry.customer_id'),
            'description' => __('validation.attr.request_inquiry.description'),
            'dept_id' => __('validation.attr.request_inquiry.dept_id'),
            'pur_employee_id' => __('validation.attr.request_inquiry.pur_employee_id'),
            'employee_id' => __('validation.attr.request_inquiry.employee_id'),
            'address' => __('validation.attr.request_inquiry.address'),
            'port_of_loading' => __('validation.attr.request_inquiry.port_of_loading'),
            'items' => __('validation.attr.request_inquiry.items'),
            'items.*.item_id' => __('validation.attr.request_inquiry.item_id'),
            'items.*.quantity9' => __('validation.attr.request_inquiry.quantity9'),
        ];
    }
}
