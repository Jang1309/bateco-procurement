<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale mặc định cho API theo Accept-Language (phiên đăng nhập có thể được ghi đè trong EnsureTokenNotExpired).
 */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->getPreferredLanguage(['en', 'vi']);
        app()->setLocale($locale ?: 'vi');

        return $next($request);
    }
}
