<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Users live in the Auth app's DB, so `exists:users,id` can't see them. */
class AuthUserExistsRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $id = (int) $value;
        if ($id < 1 || User::usernamesByIds([$id]) === []) {
            $fail(__('validation.exists', ['attribute' => $attribute]));
        }
    }
}
