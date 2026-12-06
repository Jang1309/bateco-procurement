<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\ApiFormRequest;

class InventoryCatalogIndexRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', 'max:50'],
            'order' => ['nullable', 'in:asc,desc'],
            'is_active' => ['nullable', 'boolean'],
            'include_inactive' => ['nullable', 'boolean'],
            'filters' => ['nullable', 'array'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'is_active' => $this->booleanOrNull('is_active'),
            'include_inactive' => $this->boolean('include_inactive'),
        ]);
    }

    private function booleanOrNull(string $key): ?bool
    {
        if (! $this->exists($key) || $this->input($key) === null || $this->input($key) === '') {
            return null;
        }

        return filter_var($this->input($key), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
