<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\SyncJobPositionModulesRequest;
use App\Http\Requests\AccessControl\SyncUserFunctionsRequest;
use App\Services\AccessControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessControlController extends Controller
{
    public function __construct(
        private readonly AccessControlService $accessControl,
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.access_control.catalog'),
            'data' => $this->accessControl->catalog(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function jobPositionModules(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.access_control.job_position_modules'),
            'data' => $this->accessControl->jobPositionModuleRows(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function syncJobPositionModules(SyncJobPositionModulesRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $this->accessControl->syncJobPositionModules(
            (int) $validated['department_id'],
            (string) $validated['job_position_id'],
            $validated['module_ids'] ?? [],
        );

        return response()->json([
            'success' => true,
            'message' => __('api.access_control.updated'),
            'data' => null,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function userFunctions(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('api.access_control.user_functions'),
            'data' => $this->accessControl->userFunctionRows(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function syncUserFunctions(SyncUserFunctionsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $this->accessControl->syncUserFunctions(
            (int) $validated['user_id'],
            $validated['function_ids'] ?? [],
        );

        return response()->json([
            'success' => true,
            'message' => __('api.access_control.updated'),
            'data' => null,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
