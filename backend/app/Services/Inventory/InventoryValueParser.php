<?php

namespace App\Services\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class InventoryValueParser
{
    public function rejectUnknown(array $input, array $allowed): void
    {
        $extra = array_values(array_diff(array_keys($input), $allowed));
        if ($extra === []) {
            return;
        }

        throw ValidationException::withMessages([
            $extra[0] => __('api.inventory.field_not_allowed'),
        ]);
    }

    public function decimal(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value) || is_array($value)) {
            return $this->failDecimal($field);
        }
        if (is_int($value)) {
            $text = (string) $value;
        } elseif (is_float($value)) {
            $text = rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
            $text = $text === '' ? '0' : $text;
        } else {
            $text = trim((string) $value);
        }

        if (! preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/', $text)) {
            return $this->failDecimal($field);
        }

        return $text;
    }

    public function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = substr(trim((string) $value), 0, 10);
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $text);
        } catch (\Throwable) {
            $day = null;
        }
        $errors = CarbonImmutable::getLastErrors();
        $warningCount = is_array($errors) ? (int) ($errors['warning_count'] ?? 0) : 0;
        $errorCount = is_array($errors) ? (int) ($errors['error_count'] ?? 0) : 0;
        if (! $day instanceof CarbonImmutable || $warningCount > 0 || $errorCount > 0 || $day->format('Y-m-d') !== $text) {
            throw ValidationException::withMessages([
                $field => __('api.inventory.date_invalid'),
            ]);
        }

        return $day->format('Y-m-d');
    }

    public function requireDateOrder(?string $manufacturing, ?string $expiry): void
    {
        if ($manufacturing !== null && $expiry !== null && $manufacturing > $expiry) {
            throw ValidationException::withMessages([
                'expiry_date' => __('api.inventory.date_order'),
            ]);
        }
    }

    public function text(mixed $value, string $field, int $max, bool $required = false): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            if ($required) {
                throw ValidationException::withMessages([
                    $field => __('api.inventory.required'),
                ]);
            }

            return null;
        }
        $text = trim((string) $value);
        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages([
                $field => __('api.inventory.too_long'),
            ]);
        }

        return $text;
    }

    public function version(mixed $value): int
    {
        if (! is_int($value) && ! (is_string($value) && preg_match('/^[1-9]\d*$/', $value))) {
            throw ValidationException::withMessages([
                'version' => __('api.inventory.version_required'),
            ]);
        }

        return (int) $value;
    }

    private function failDecimal(string $field): never
    {
        throw ValidationException::withMessages([
            $field => __('api.inventory.decimal'),
        ]);
    }
}
