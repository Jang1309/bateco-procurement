<?php

namespace App\Http\Requests\Currency;

use App\Http\Requests\ApiFormRequest;
use App\Repositories\CurrencyRepository;

class UpdateCurrencyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = (int) ($this->route('currency') ?? 0);

        return [
            'code' => [
                'sometimes',
                'string',
                'size:3',
                'regex:/^[A-Za-z0-9]{3}$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($id): void {
                    $code = strtoupper(trim((string) $value));
                    if (app(CurrencyRepository::class)->codeExists($code, $id > 0 ? $id : null)) {
                        $fail(__('api.currency.code_exists'));
                    }
                },
            ],
            'name' => ['required', 'string', 'max:20'],
            'name_english' => ['nullable'],
            'subunit' => ['nullable'],
            'subunit_english' => ['nullable'],
            'symbol' => ['nullable'],
            'decimal_round' => ['nullable'],
            'money_diff_value' => ['nullable'],
            'vat_diff_value' => ['nullable'],
            'rate_operator' => ['nullable'],
            'segment_account1' => ['nullable'],
            'segment_account2' => ['nullable'],
            'segment_account3' => ['nullable'],
            'start_date' => ['nullable'],
            'buying_rate' => ['nullable'],
            'selling_rate' => ['nullable'],
            'description' => ['nullable'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }

        if ($this->has('rate_operator')) {
            $this->merge(['rate_operator' => $this->boolean('rate_operator')]);
        }
    }

    public function attributes(): array
    {
        return [
            'name' => __('validation.attr.currency.name'),
            'name_english' => __('validation.attr.currency.name_english'),
            'subunit' => __('validation.attr.currency.subunit'),
            'subunit_english' => __('validation.attr.currency.subunit_english'),
            'code' => __('validation.attr.currency.code'),
        ];
    }
}
