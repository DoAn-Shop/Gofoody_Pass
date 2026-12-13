<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// cache.headers (SetCacheHeaders) bỏ qua phản hồi lỗi, nên endpoint cấp token dùng lớp này để mọi mã trạng thái
// (200, 302, 401, 403, 429, 503) đều no-store. Đặt trước auth/role/throttle để bọc cả lỗi do các lớp đó sinh ra.
class PreventResponseCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
