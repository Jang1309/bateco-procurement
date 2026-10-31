<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InternalAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionAccessController extends Controller
{
    public function __construct(
        private readonly InternalAuthorizationService $authorization,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->authorization->accessPayload($user),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
