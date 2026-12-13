<?php

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Bảng exception → HTTP → code. Laravel đã đổi sẵn ModelNotFound → 404,
// AuthorizationException → 403, ThrottleRequests → 429 thành HttpException trước khi gọi tới đây.
class ApiExceptionRenderer
{
    private const HTTP_CODES = [
        400 => 'BAD_REQUEST',
        401 => 'UNAUTHENTICATED',
        403 => 'FORBIDDEN',
        404 => 'NOT_FOUND',
        405 => 'METHOD_NOT_ALLOWED',
        429 => 'TOO_MANY_REQUESTS',
        503 => 'SERVICE_UNAVAILABLE',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null; // web admin giữ trang lỗi mặc định
        }

        if ($e instanceof BusinessException) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->errors);
        }

        if ($e instanceof ValidationException) {
            return ApiResponse::error('VALIDATION_ERROR', __('api.errors.VALIDATION_ERROR'), $e->status, $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::fromStatus(401);
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

        if ($status < 500 || $status === 503) {
            return self::fromStatus($status, $e->getHeaders());
        }

        // Luôn ẩn chi tiết kể cả APP_DEBUG=true; chi tiết nằm trong log, tra bằng request_id.
        return ApiResponse::error('SERVER_ERROR', __('api.errors.SERVER_ERROR'), 500,
            meta: ['request_id' => Context::get('request_id')]);
    }

    private static function fromStatus(int $status, array $headers = []): JsonResponse
    {
        // 4xx hiếm gặp (413, 419…) giữ nguyên HTTP status, code chung BAD_REQUEST.
        $code = self::HTTP_CODES[$status] ?? 'BAD_REQUEST';

        return ApiResponse::error($code, __('api.errors.'.$code), $status, headers: $headers);
    }
}
