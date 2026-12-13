<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Ai\AiProviderInterface;
use App\Services\Ai\OpenAiCompatibleProvider;
use App\Services\Minigame\RandomSource;
use App\Services\Minigame\SecureRandomSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Một lớp cho mọi provider OpenAI-compatible, chọn bằng AI_PROVIDER.
        $this->app->bind(AiProviderInterface::class, OpenAiCompatibleProvider::class);
        // CSPRNG cho Minigame; test thay bằng nguồn cố định.
        $this->app->bind(RandomSource::class, SecureRandomSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Mặc định: 60/phút/user, khách chưa đăng nhập tính theo IP.
        // throttle chạy trước auth:sanctum nên phải chỉ rõ guard sanctum (guard mặc định web luôn null).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user('sanctum')?->id ?: $request->ip()));

        // Login 5/phút theo IP + login; đếm mọi lần gọi, chặt hơn "sai 5 lần/phút".
        // throttle chạy trước Form Request nên tự chuẩn hóa login giống LoginRequest.
        RateLimiter::for('login', function (Request $request) {
            $login = $request->input('login');

            return Limit::perMinute(5)->by($request->ip().'|'.(is_string($login) ? mb_strtolower(trim($login)) : ''));
        });

        // Đăng nhập Google 10/phút theo IP (gồm cả lần gửi mật khẩu để liên kết).
        RateLimiter::for('google-login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Register 5/phút theo IP, chống spam tạo tài khoản.
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Forgot/reset 5/phút theo IP + email, đếm riêng từng endpoint (path trong key);
        // thêm trần theo email (không theo IP) để đổi IP cũng không dò được OTP: forgot 3/10 phút, reset 10/10 phút.
        RateLimiter::for('password-reset', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';
            $perEmail = $request->is('*/forgot-password') ? 3 : 10;

            return [
                Limit::perMinute(5)->by($request->path().'|'.$request->ip().'|'.$email),
                Limit::perMinutes(10, $perEmail)->by($request->path().'|email|'.$email),
            ];
        });

        // Chức năng chỉ admin. Không dùng Gate::before để admin không vượt Policy sở hữu.
        Gate::define('admin', fn (User $user) => $user->role === UserRole::Admin);
    }
}
