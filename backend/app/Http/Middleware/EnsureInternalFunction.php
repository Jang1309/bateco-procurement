<?php

namespace App\Http\Middleware;

use App\Services\InternalAuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInternalFunction
{
    public function __construct(
        private readonly InternalAuthorizationService $authorization,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleCode, string $functionCode): Response
    {
        $this->authorization->authorize($request->user(), $moduleCode, $functionCode);

        return $next($request);
    }
}
