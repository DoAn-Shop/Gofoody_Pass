<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Chống clickjacking cho web Admin/Staff: không trang nào được nhúng vào iframe, kể cả cùng nguồn
// (web quản trị không tự nhúng trang nào). Chỉ gắn ở nhóm route /admin; API, VNPay IPN/return không đi qua đây.
final class DenyFraming
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
