<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

// Envelope chuẩn: luôn đủ success, message, data, errors, meta; lỗi thêm code.
final class ApiResponse
{
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, ?array $meta = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message ?? __('api.ok'),
            'data' => $data,
            'errors' => null,
            'meta' => $meta,
        ], $status, options: JSON_UNESCAPED_UNICODE);
    }

    // $data: danh sách đã định dạng (vd. Resource::collection($p)); mặc định lấy items của paginator.
    public static function paginated(LengthAwarePaginator $paginator, mixed $data = null, ?string $message = null): JsonResponse
    {
        return self::success($data ?? $paginator->items(), $message, meta: [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public static function error(string $code, string $message, int $status, mixed $errors = null, ?array $meta = null, array $headers = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'data' => null,
            'errors' => $errors,
            'meta' => $meta,
        ], $status, $headers, JSON_UNESCAPED_UNICODE);
    }
}
