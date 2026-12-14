<?php

use App\Http\Middleware\EnsureAppBoundToken;
use App\Http\Middleware\EnsureInternalFunction;
use App\Http\Middleware\EnsureInternalUser;
use App\Http\Middleware\EnsureSupplierUser;
use App\Http\Middleware\RequireUploadScanning;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\SetApiLocale;
use App\Http\Responses\ApiJson;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Dedicated group: do NOT use api append (Ensure* before auth would bypass policies).
            Route::middleware('mobile')
                ->group(base_path('routes/mobile.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [RequireUploadScanning::class]);

        $middleware->api(prepend: [
            SetApiLocale::class,
            RequireUploadScanning::class,
        ]);

        $middleware->group('mobile', [
            SetApiLocale::class,
            RequireUploadScanning::class,
            SubstituteBindings::class,
        ]);

        $middleware->alias([
            'internal' => EnsureInternalUser::class,
            'supplier' => EnsureSupplierUser::class,
            'internal.fn' => EnsureInternalFunction::class,
            'app.bound' => EnsureAppBoundToken::class,
            'auth.proxy' => \App\Http\Middleware\AuthenticateViaAuth::class,
            'uploads.scan' => ScanUploads::class,
        ]);

        // IIS / reverse proxy: trust X-Forwarded-* from local ARR/proxy only (hardcoded).
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_AWS_ELB
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApiLike = static fn (Request $request): bool => $request->is('api/*') || $request->is('mobile/*');

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            $messages = collect($e->errors())
                ->flatten()
                ->filter(fn ($message) => is_string($message) && trim($message) !== '')
                ->values();

            $message = $messages->isNotEmpty()
                ? $messages->take(3)->implode(' ')
                : __('api.exceptions.validation_payload');

            return ApiJson::error(
                $request,
                422,
                'VALIDATION_ERROR',
                $message,
                ['fields' => $e->errors()]
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                401,
                'UNAUTHENTICATED',
                __('api.exceptions.unauthenticated')
            );
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                403,
                'FORBIDDEN',
                __('api.exceptions.forbidden')
            );
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                404,
                'RESOURCE_NOT_FOUND',
                __('api.exceptions.model_not_found')
            );
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                404,
                'ROUTE_NOT_FOUND',
                __('api.exceptions.route_not_found')
            );
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                405,
                'METHOD_NOT_ALLOWED',
                __('api.exceptions.method_not_allowed')
            );
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                429,
                'TOO_MANY_REQUESTS',
                __('api.exceptions.too_many_requests')
            );
        });

        $exceptions->render(function (QueryException $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            Log::error('Database query exception.', [
                'message' => $e->getMessage(),
                'sql' => $e->getSql(),
                'bindings' => $e->getBindings(),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                500,
                'DATABASE_ERROR',
                __('api.exceptions.database')
            );
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            $status = $e->getStatusCode();
            $message = $status >= 500
                ? __('api.exceptions.http_server')
                : ($e->getMessage() ?: __('api.exceptions.http_client'));

            return ApiJson::error(
                $request,
                $status,
                'HTTP_EXCEPTION',
                $message
            );
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApiLike) {
            if (! $isApiLike($request)) {
                return null;
            }

            Log::error('Unhandled API exception.', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            $locale = $request->getPreferredLanguage(['en', 'vi']);
            app()->setLocale($locale ?: 'vi');

            return ApiJson::error(
                $request,
                500,
                'INTERNAL_SERVER_ERROR',
                __('api.exceptions.internal')
            );
        });
    })->create();
