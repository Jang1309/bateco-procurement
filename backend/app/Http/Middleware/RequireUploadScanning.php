<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiJson;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

final class RequireUploadScanning
{
    public function __construct(private readonly Router $router) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->files->count() === 0) {
            return $next($request);
        }

        foreach ($this->router->gatherRouteMiddleware($request->route()) as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, ScanUploads::class.':')) {
                return $next($request);
            }
        }

        return ApiJson::error($request, 422, 'INVALID_UPLOAD', __('uploads.invalid'));
    }
}
