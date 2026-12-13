<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\BusinessException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\DenyFraming;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\PrepareApiRequest;
use App\Http\Middleware\PreventResponseCaching;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // prepend chèn lên đầu: gọi PrepareApiRequest trước để thứ tự chạy là AssignRequestId → PrepareApiRequest → ...,
        // nhờ vậy lỗi sớm (413, 503) cũng đúng ngôn ngữ.
        $middleware->prepend(PrepareApiRequest::class);
        $middleware->prepend(AssignRequestId::class);
        $middleware->throttleApi();
        $middleware->alias(['account.active' => EnsureAccountActive::class, 'role' => EnsureUserHasRole::class, 'no-store' => PreventResponseCaching::class]);
        // Không có mục này thì bộ sắp xếp ưu tiên đẩy auth lên trước no-store, 302/401 lọt ra ngoài no-store.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, PreventResponseCaching::class);
        // N-11: DenyFraming ngoài cùng nhóm /admin, để cả redirect đăng nhập, 403, 419 CSRF cũng mang X-Frame-Options.
        $middleware->prependToPriorityList(EncryptCookies::class, DenyFraming::class);
        // Chỉ áp dụng cho web: API luôn được ép Accept JSON (PrepareApiRequest) nên nhận 401 JSON, không bị redirect.
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
        // Tunnel HTTPS (ngrok/cloudflared) chạy trên máy này, gọi vào app bằng HTTP từ loopback: chỉ tin X-Forwarded-Proto
        // để form/redirect/asset giữ https. Không tin Host/For/Port: host trong thư vẫn lấy APP_URL, rate limit vẫn theo IP thật của kết nối.
        $middleware->trustProxies(at: ['127.0.0.1', '::1'], headers: Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(BusinessException::class);
        $exceptions->render(new ApiExceptionRenderer);
    })->create();
