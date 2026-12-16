<?php

namespace App\Http\Requests\QuoteManagement;

use App\Http\Requests\ApiFormRequest;
use App\Repositories\CurrencyRepository;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Rules\CurrencyCodeActiveRule;
use App\Services\LookupService;
use App\Rules\QuoteManagementRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RespondToQuotationRequest extends ApiFormRequest
{
    /** Length of B30BizDoc.Description in Bravo, which also receives the typed payment terms. */
    private const BRAVO_DESCRIPTION_MAX = 254;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z0-9]{3}$/', new CurrencyCodeActiveRule],
            'currency_rate' => [
                Rule::requiredIf(fn () => strtoupper(trim((string) $this->input('currency_code'))) !== 'VND'),
                'nullable',
                'numeric',
                'min:0.000001',
            ],
            'description' => ['nullable', 'string', 'max:4000'],
            'payment_terms_code' => ['nullable', 'string', 'max:32'],
            'payment_terms_note' => ['nullable', 'string', 'max:500'],
            'ship_via_code' => ['nullable', 'string', 'max:32'],
            'freight_terms_code' => ['nullable', 'string', 'max:32'],
            'fob_point_code' => ['nullable', 'string', 'max:32'],
            'port_of_loading' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.response_type' => ['required', 'string', Rule::in(['quote', 'no_quote'])],
            'items.*.moq' => ['required_if:items.*.response_type,quote', 'nullable', 'numeric', 'gt:0'],
            'items.*.unit_price_before_tax' => ['required_if:items.*.response_type,quote', 'nullable', 'numeric', 'gt:0'],
            'items.*.tax_code' => ['nullable', 'string', 'max:32'],
            'items.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.unit_price_after_tax' => ['nullable', 'numeric', 'min:0'],
            'items.*.lead_time_days' => ['nullable', 'integer', 'min:0'],
            'items.*.origin' => ['nullable', 'string', 'size:2'],
            'items.*.manufacturer' => ['nullable', 'string', 'max:500'],
            'items.*.invoice_item_name' => ['nullable', 'string', 'max:500'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quote_valid_until' => ['nullable', 'date_format:Y-m-d'],
            'items.*.specification' => ['nullable', 'string', 'max:4000'],
            'items.*.remark' => ['nullable', 'string', 'max:2000'],
            'items.*.no_quote_reason' => ['required_if:items.*.response_type,no_quote', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $validator->getData();
            $texts = [$data['description'] ?? '', $data['payment_terms_note'] ?? '', $data['payment_terms_code'] ?? ''];
            // Anything that is not text already failed its own rule.
            if (array_filter($texts, is_string(...)) !== $texts || trim($texts[1]) === '' || trim($texts[2]) !== '') {
                return;
            }
            // Cutting the text could change the agreed terms, so the supplier shortens it.
            $over = mb_strlen(QuotationRepository::descriptionWithPaymentNote($texts[0], $texts[1])) - self::BRAVO_DESCRIPTION_MAX;
            if ($over > 0) {
                $validator->errors()->add('payment_terms_note', __('validation.fields.supplier_portal.payment_terms_note_too_long', ['over' => $over]));
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('currency_code')) {
            $this->merge(['currency_code' => strtoupper(trim((string) $this->input('currency_code')))]);
        }
    }

    public function attributes(): array
    {
        return [
            'currency_code' => __('validation.attributes.currency_code'),
            'currency_rate' => __('validation.attr.supplier_portal.currency_rate'),
            'payment_terms_note' => __('validation.attr.supplier_portal.payment_terms_note'),
        ];
    }

    public function messages(): array
    {
        return [
            'currency_rate.required' => __('validation.fields.supplier_portal.currency_rate_required'),
            'currency_rate.required_if' => __('validation.fields.supplier_portal.currency_rate_required'),
            'currency_rate.numeric' => __('validation.fields.supplier_portal.currency_rate_invalid'),
            'currency_rate.min' => __('validation.fields.supplier_portal.currency_rate_min'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function validatedItems(): array
    {
        $items = [];
        foreach ($this->validated('items') as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'response_type' => (string) $row['response_type'],
                'moq' => array_key_exists('moq', $row) && $row['moq'] !== null && $row['moq'] !== ''
                    ? (float) $row['moq']
                    : null,
                'unit_price_before_tax' => isset($row['unit_price_before_tax']) ? (float) $row['unit_price_before_tax'] : null,
                'tax_code' => isset($row['tax_code']) ? trim((string) $row['tax_code']) : null,
                'vat_rate' => isset($row['vat_rate'])
                    ? QuoteManagementRule::clampVatRate($row['vat_rate'])
                    : null,
                'unit_price_after_tax' => isset($row['unit_price_after_tax']) ? (float) $row['unit_price_after_tax'] : null,
                'lead_time_days' => isset($row['lead_time_days']) ? (int) $row['lead_time_days'] : null,
                'origin' => $this->normalizeOriginCode($row['origin'] ?? null),
                'unit' => isset($row['unit']) ? trim((string) $row['unit']) : null,
                'quote_valid_until' => $row['quote_valid_until'] ?? null,
                'invoice_item_name' => isset($row['invoice_item_name']) ? trim((string) $row['invoice_item_name']) : null,
                'manufacturer' => isset($row['manufacturer']) ? trim((string) $row['manufacturer']) : null,
                'specification' => isset($row['specification']) ? trim((string) $row['specification']) : null,
                'remark' => isset($row['remark']) ? trim((string) $row['remark']) : null,
                'no_quote_reason' => isset($row['no_quote_reason']) ? trim((string) $row['no_quote_reason']) : null,
            ];
        }

        return $items;
    }

    private function normalizeOriginCode(mixed $value): ?string
    {
        $code = strtoupper(trim((string) $value));
        if ($code === '') {
            return null;
        }

        $lookup = app(LookupService::class);
        if ($lookup->originName($code) === null) {
            return null;
        }

        return $code;
    }

    public function validatedCurrencyRate(): float
    {
        $code = strtoupper(trim((string) $this->validated('currency_code')));
        $rate = $this->validated('currency_rate');
        if ($rate !== null && $rate !== '' && (float) $rate > 0) {
            return (float) $rate;
        }

        return app(CurrencyRepository::class)->buyingRateForCode($code);
    }

    /**
     * @return array{
     *   description: string,
     *   payment_terms_code: string,
     *   payment_terms_note: string,
     *   ship_via_code: string,
     *   freight_terms_code: string,
     *   fob_point_code: string,
     *   port_of_loading: string,
     * }
     */
    public function validatedHeader(): array
    {
        $validated = $this->validated();

        return [
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : '',
            'payment_terms_code' => isset($validated['payment_terms_code']) ? trim((string) $validated['payment_terms_code']) : '',
            // The supplier's own wording replaces the list choice, never adds to it.
            'payment_terms_note' => trim((string) ($validated['payment_terms_code'] ?? '')) === '' ? trim((string) ($validated['payment_terms_note'] ?? '')) : '',
            'ship_via_code' => isset($validated['ship_via_code']) ? trim((string) $validated['ship_via_code']) : '',
            'freight_terms_code' => isset($validated['freight_terms_code']) ? trim((string) $validated['freight_terms_code']) : '',
            'fob_point_code' => isset($validated['fob_point_code']) ? trim((string) $validated['fob_point_code']) : '',
            'port_of_loading' => isset($validated['port_of_loading']) ? trim((string) $validated['port_of_loading']) : '',
        ];
    }
}
