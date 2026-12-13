<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

// Đặt sau auth (sanctum hoặc web). User bị khóa: API xóa token đang dùng và trả 401 để app về màn đăng nhập;
// web admin hủy session rồi chuyển về trang đăng nhập kèm lỗi ACCOUNT_LOCKED.
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->status === UserStatus::Locked) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            } elseif ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('admin.login')->withErrors(['login' => __('api.errors.ACCOUNT_LOCKED')]);
            }

            throw new AuthenticationException;
        }

        return $next($request);
    }
}
