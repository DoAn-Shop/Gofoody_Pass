<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Middleware global (để cả 404 route không tồn tại cũng được áp dụng), chỉ tác động tới api/*.
class PrepareApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            // App quên gửi Accept vẫn nhận JSON, và auth không cố chuyển hướng tới route('login').
            $request->headers->set('Accept', 'application/json');
            app()->setLocale($request->getPreferredLanguage(['vi', 'en']) ?? 'vi');

            // JSON hỏng thì Laravel coi body là rỗng → 422 "không được để trống" ở mọi trường, dễ hiểu lầm.
            $body = $request->getContent();
            if ($request->isJson() && trim($body) !== '' && ! json_validate($body)) {
                return ApiResponse::error('BAD_REQUEST', __('api.invalid_json'), 400);
            }
        }

        return $next($request);
    }
}
