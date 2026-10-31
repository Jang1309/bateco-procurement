<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Validation\Validator;

/**
 * Chuẩn hóa / validate chuỗi (text, username, phone).
 */
class NormalizeStringRule implements ValidationRule, ValidatorAwareRule
{
    private const MODE_TEXT = 'text';

    private const MODE_USERNAME = 'username';

    private const MODE_PHONE = 'phone';

    private const USERNAME_STRICT_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,99}$/';

    private const USERNAME_INTERNAL_PATTERN = '/^\S{3,100}$/';

    private const PHONE_VN_PATTERN = '/^0[0-9]{9,10}$/';

    private const PHONE_INTERNATIONAL_PATTERN = '/^(0[0-9]{9,10}|\+[1-9][0-9]{6,14})$/';

    protected Validator $validator;

    public function __construct(
        private readonly string $mode = self::MODE_TEXT,
        private readonly bool $strict = true,
        private readonly bool $lowercase = false,
        private readonly bool $international = false,
    ) {}

    public static function username(bool $strict = true, bool $lowercase = false): self
    {
        return new self(self::MODE_USERNAME, strict: $strict, lowercase: $lowercase);
    }

    public static function phone(bool $international = false): self
    {
        return new self(self::MODE_PHONE, international: $international);
    }

    public function setValidator(Validator $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        match ($this->mode) {
            self::MODE_USERNAME => $this->validateUsername($attribute, $value, $fail),
            self::MODE_PHONE => $this->validatePhone($attribute, $value, $fail),
            default => $this->validateText($attribute, $value),
        };
    }

    private function validateText(string $attribute, mixed $value): void
    {
        if ($value === null || ! is_scalar($value)) {
            $this->validator->setValue($attribute, $value);

            return;
        }

        $normalized = trim((string) $value);
        if ($this->lowercase) {
            $normalized = mb_strtolower($normalized);
        }

        $this->validator->setValue($attribute, $normalized);
    }

    private function validateUsername(string $attribute, mixed $value, Closure $fail): void
    {
        $username = trim((string) $value);
        if ($username !== '' && $this->lowercase) {
            $username = mb_strtolower($username);
        }

        $this->validator->setValue($attribute, $username);

        if ($username === '') {
            return;
        }

        $pattern = $this->strict ? self::USERNAME_STRICT_PATTERN : self::USERNAME_INTERNAL_PATTERN;
        if (preg_match($pattern, $username) !== 1) {
            $fail(__($this->strict ? 'validation.username_format' : 'validation.username_internal_format'));
        }
    }

    private function validatePhone(string $attribute, mixed $value, Closure $fail): void
    {
        $tel = $this->normalizePhone((string) $value);
        $this->validator->setValue($attribute, $tel);

        if ($tel === '') {
            return;
        }

        $pattern = $this->international ? self::PHONE_INTERNATIONAL_PATTERN : self::PHONE_VN_PATTERN;
        if (preg_match($pattern, $tel) !== 1) {
            $fail(__('validation.phone_format'));
        }
    }

    private function normalizePhone(string $tel): string
    {
        $tel = trim($tel);
        if ($tel === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $tel) ?? '';
        if ($digits === '') {
            return '';
        }

        if ($this->international) {
            if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
                return '0'.substr($digits, 2);
            }
            if (str_starts_with($digits, '0') && strlen($digits) >= 10 && strlen($digits) <= 11) {
                return $digits;
            }

            return '+'.$digits;
        }

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            return '0'.substr($digits, 2);
        }

        if (! str_starts_with($digits, '0') && strlen($digits) >= 9 && strlen($digits) <= 10) {
            return '0'.$digits;
        }

        return $digits;
    }
}
