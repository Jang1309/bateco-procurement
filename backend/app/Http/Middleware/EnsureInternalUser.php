<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInternalUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // The UI sends its current language; the cached identity can lag behind a language switch.
        if ($user && ! $request->hasHeader('Accept-Language')) {
            $lang = strtolower(trim((string) ($user->language ?? '')));
            app()->setLocale(in_array($lang, ['en', 'english'], true) ? 'en' : 'vi');
        }

        if (! $user || ! $user->isInternalLike()) {
            return ApiJson::error(
                $request,
                403,
                'FORBIDDEN',
                __('api.middleware.internal_user_only')
            );
        }

        return $next($request);
    }
}
