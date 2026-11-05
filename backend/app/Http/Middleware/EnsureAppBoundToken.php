<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use App\Models\SsoApplication;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Progressive app-bound token enforcement.
 * When config auth.tokens.enforce_app_bound=false, legacy tokens with only api:access still work.
 */
class EnsureAppBoundToken
{
    public function handle(Request $request, Closure $next, string $appCode): Response
    {
        if (! config('auth.tokens.enforce_app_bound', false)) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $required = $this->abilityForApp($appCode);
        if ($required === null) {
            return $next($request);
        }

        if ($token->can($required) || $token->can('*')) {
            return $next($request);
        }

        // Legacy PAT: only api:access and no app ability — reject in strict mode
        return ApiJson::error(
            $request,
            403,
            'TOKEN_APP_MISMATCH',
            __('api.middleware.token_app_mismatch')
        );
    }

    private function abilityForApp(string $appCode): ?string
    {
        return match (strtolower(trim($appCode))) {
            SsoApplication::CODE_PROCUREMENT => 'procurement:access',
            SsoApplication::CODE_PORTAL => 'portal:access',
            SsoApplication::CODE_BOFFICE => 'boffice:access',
            SsoApplication::CODE_ADMIN => 'admin:access',
            SsoApplication::CODE_HRIS => 'hris:access',
            default => null,
        };
    }
}
