<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * JSON lỗi/thành công thống nhất cho API (dùng chung middleware & bootstrap).
 */
final class ApiJson
{
    public static function error(
        Request $request,
        int $status,
        string $errorCode,
        string $message,
        array $details = []
    ): JsonResponse {
        $requestId = $request->headers->get('X-Request-Id') ?: (string) Str::uuid();

        return response()->json([
            'success' => false,
            'error' => [
                'code' => $errorCode,
                'message' => $message,
                'details' => $details,
            ],
            'meta' => [
                'request_id' => $requestId,
                'timestamp' => now()->toISOString(),
                'path' => '/'.$request->path(),
                'method' => $request->method(),
            ],
        ], $status)->header('X-Request-Id', $requestId);
    }
}
