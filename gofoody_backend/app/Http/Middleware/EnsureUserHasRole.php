<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Dùng sau auth: role:customer, role:staff,admin. Admin không tự kế thừa staff, route phải ghi rõ.
// Sai vai trò: API → 403 FORBIDDEN (ApiExceptionRenderer), web → trang errors/403.
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // from() ném lỗi khi gõ sai tên vai trò trong route, lộ lỗi ngay lúc phát triển.
        $allowed = array_map(UserRole::from(...), $roles);

        if (! in_array($request->user()?->role, $allowed, true)) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
