<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Thiết lập locale (Accept-Language) trước khi validate để message đa ngôn ngữ.
 */
abstract class ApiFormRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $locale = $this->getPreferredLanguage(['en', 'vi']);
        app()->setLocale($locale ?: 'vi');
    }
}
