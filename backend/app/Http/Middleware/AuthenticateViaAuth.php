<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use App\Services\AuthIdentityClient;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateViaAuth
{
    public function __construct(
        private readonly AuthIdentityClient $identity,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return ApiJson::error($request, 401, 'UNAUTHENTICATED', __('api.exceptions.unauthenticated'));
        }

        $base = rtrim((string) config('services.identity.url'), '/');
        if ($base === '') {
            return ApiJson::error($request, 503, 'AUTH_UNAVAILABLE', __('api.exceptions.unauthenticated'));
        }

        $path = str_starts_with($request->path(), 'mobile/')
            ? '/mobile/auth/introspect'
            : '/api/auth/introspect';

        try {
            $response = Http::timeout(15)
                ->withToken($token)
                ->acceptJson()
                ->get($base.$path);
        } catch (ConnectionException) {
            return ApiJson::error($request, 503, 'AUTH_UNAVAILABLE', __('api.exceptions.unauthenticated'));
        }

        $payload = $response->json();
        if ($response->status() === 401 && $this->allowsMeFallback($request)) {
            $me = $this->introspectViaMe($base, $token);
            if ($me !== null) {
                [$response, $payload] = $me;
            }
        }

        if (! $response->successful()) {
            return response($response->body(), $response->status())
                ->header('Content-Type', $response->header('Content-Type') ?: 'application/json');
        }

        if (! is_array($payload)) {
            return ApiJson::error($request, 503, 'AUTH_UNAVAILABLE', __('api.exceptions.unauthenticated'));
        }

        $user = $this->identity->userFromIntrospect($payload);
        $request->setUserResolver(static fn () => $user);
        // Services read the user via auth()->user(), which only sees the guard, not the request resolver.
        Auth::setUser($user);

        return $next($request);
    }

    /**
     * Admin app tokens fail introspect (bound to procurement) but pass /me, which B-Office uses.
     * Limited to the routes Admin calls; authorization still runs via internal.fn.
     */
    private function allowsMeFallback(Request $request): bool
    {
        return $request->is('api/system/access-control/*', 'api/lookup/departments', 'api/lookup/positions');
    }

    /** @return array{0: \Illuminate\Http\Client\Response, 1: array<string, mixed>}|null */
    private function introspectViaMe(string $base, string $token): ?array
    {
        try {
            $response = Http::timeout(15)->withToken($token)->acceptJson()->get($base.'/api/auth/me');
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }

        $json = $response->json();
        $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
        if (! is_array($data)) {
            return null;
        }

        // /me has no token_abilities, so app.bound treats this like a legacy token.
        return [$response, is_array($data['user'] ?? null) ? $data : ['user' => $data]];
    }
}
