<?php

namespace App\Rules;

use App\Repositories\CurrencyRepository;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CurrencyCodeActiveRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = strtoupper(trim((string) $value));
        if ($code === '' || strlen($code) !== 3) {
            $fail(__('validation.size.string', ['attribute' => $attribute, 'size' => 3]));

            return;
        }

        $repository = app(CurrencyRepository::class);
        if (! $repository->activeCodeExists($code)) {
            $fail(__('api.currency.not_found'));
        }
    }
}
