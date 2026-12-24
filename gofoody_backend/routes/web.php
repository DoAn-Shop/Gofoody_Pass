<?php

use App\Http\Controllers\Admin\AccountLinkController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BatchController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ChatImageController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FirebaseController;
use App\Http\Controllers\Admin\MinigameController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PostReportController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReviewReportController;
use App\Http\Controllers\Admin\SepayReceiptController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StockMovementController;
use App\Http\Controllers\Admin\SupportRequestController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\DenyFraming;
use App\Http\Middleware\RememberAdminList;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $apk = (string) config('gofoody.android_apk_url');

    // Chỉ nhận https hoặc đường dẫn nội bộ; "//máy-khác" và "/\máy-khác" là địa chỉ ngoài.
    $https = str_starts_with(strtolower($apk), 'https://') && filter_var($apk, FILTER_VALIDATE_URL);
    $local = preg_match('#\A/(?![/\\\\])\S*\z#', $apk);

    return view('landing', ['apkUrl' => $https || $local ? $apk : null]);
})->withoutMiddleware('web');

Route::prefix('admin')->name('admin.')->middleware(DenyFraming::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        // Dùng chung limiter login với API (cùng trường login): 5/phút theo IP + login.
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
        // Quên mật khẩu Admin/Staff. Dùng chung limiter password-reset với API (theo IP+email và theo email).
        Route::get('/forgot-password', [AccountLinkController::class, 'showForgot'])->name('password.request');
        Route::post('/forgot-password', [AccountLinkController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('password.email');
    });

    // Liên kết ký có hạn gửi qua email (AccountLinkService). Không nằm trong guest để người đang đăng nhập vẫn mở được.
    Route::middleware('cache.headers:private;no_store')->group(function () {
        Route::get('/reset-password/{user}', [AccountLinkController::class, 'showReset'])->where('user', '[1-9][0-9]{0,17}')->name('password.reset');
        Route::post('/reset-password/{user}', [AccountLinkController::class, 'reset'])->where('user', '[1-9][0-9]{0,17}')->middleware('throttle:password-reset')->name('password.update');
        Route::get('/invitation/{user}', [AccountLinkController::class, 'showInvitation'])->where('user', '[1-9][0-9]{0,17}')->name('invitation.show');
        Route::post('/invitation/{user}', [AccountLinkController::class, 'acceptInvitation'])->where('user', '[1-9][0-9]{0,17}')->middleware('throttle:password-reset')->name('invitation.accept');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

    // JSON custom token cho trang chat staff. no-store đứng trước auth/role/throttle để cả 302/401/403/429/503 cũng không bị cache.
    Route::get('/firebase-token', [FirebaseController::class, 'token'])
        ->middleware(['no-store', 'auth', 'account.active', 'role:staff,admin', 'throttle:10,1,admin-firebase-token'])->name('firebase-token');

    Route::middleware(['auth', 'account.active', 'role:staff,admin', 'cache.headers:private;no_store', RememberAdminList::class])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])
            ->where('order', '[1-9][0-9]{0,17}')->name('orders.show');
        // Phiếu xác nhận đơn để in / lưu PDF bằng trình duyệt, cùng quyền với trang chi tiết.
        Route::get('/orders/{order}/print', [OrderController::class, 'print'])
            ->where('order', '[1-9][0-9]{0,17}')->name('orders.print');
        Route::post('/orders/{order}/transition', [OrderController::class, 'transition'])
            ->where('order', '[1-9][0-9]{0,17}')->name('orders.transition');
        Route::post('/orders/{order}/assign', [OrderController::class, 'assign'])
            ->where('order', '[1-9][0-9]{0,17}')->name('orders.assign');
        // Yêu cầu hỗ trợ: staff và admin; chỉ admin xác nhận hoàn tiền thủ công.
        Route::post('/orders/{order}/refund-request', [SupportRequestController::class, 'openRefund'])
            ->where('order', '[1-9][0-9]{0,17}')->name('orders.refund-request');
        Route::get('/support-requests', [SupportRequestController::class, 'index'])->name('support-requests.index');
        Route::get('/support-requests/{id}', [SupportRequestController::class, 'show'])
            ->where('id', '[1-9][0-9]{0,17}')->name('support-requests.show');
        Route::patch('/support-requests/{id}', [SupportRequestController::class, 'update'])
            ->where('id', '[1-9][0-9]{0,17}')->name('support-requests.update');
        Route::post('/support-requests/{id}/confirm-refund', [SupportRequestController::class, 'confirmRefund'])
            ->where('id', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('support-requests.confirm-refund');
        // Đối soát SePay: staff và admin xem, ghi chú; chỉ admin kết luận.
        Route::get('/sepay-receipts', [SepayReceiptController::class, 'index'])->name('sepay-receipts.index');
        Route::get('/sepay-receipts/{event}', [SepayReceiptController::class, 'show'])
            ->where('event', '[1-9][0-9]{0,17}')->name('sepay-receipts.show');
        Route::post('/sepay-receipts/{event}/note', [SepayReceiptController::class, 'note'])
            ->where('event', '[1-9][0-9]{0,17}')->name('sepay-receipts.note');
        Route::post('/sepay-receipts/{event}/confirm', [SepayReceiptController::class, 'confirm'])
            ->where('event', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('sepay-receipts.confirm');
        Route::post('/sepay-receipts/{event}/resolve', [SepayReceiptController::class, 'resolve'])
            ->where('event', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('sepay-receipts.resolve');
        // Lô hàng + lịch sử kho: staff xem và nhập; chỉ admin khóa/mở khóa/điều chỉnh.
        Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('/batches/create', [BatchController::class, 'create'])->name('batches.create');
        Route::post('/batches', [BatchController::class, 'store'])->name('batches.store');
        Route::get('/batches/{batch}', [BatchController::class, 'show'])
            ->where('batch', '[1-9][0-9]{0,17}')->name('batches.show');
        Route::patch('/batches/{batch}/lock', [BatchController::class, 'lock'])
            ->where('batch', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('batches.lock');
        Route::patch('/batches/{batch}/unlock', [BatchController::class, 'unlock'])
            ->where('batch', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('batches.unlock');
        Route::post('/batches/{batch}/adjust', [BatchController::class, 'adjust'])
            ->where('batch', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('batches.adjust');
        Route::delete('/batches/{batch}', [BatchController::class, 'destroy'])
            ->where('batch', '[1-9][0-9]{0,17}')->middleware('role:admin')->name('batches.destroy');
        Route::get('/stock-movements', [StockMovementController::class, 'index'])->name('stock-movements.index');
        // Sản phẩm + ảnh: staff chỉ xem; mọi thao tác ghi và form chỉ admin.
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])
            ->where('product', '[1-9][0-9]{0,17}')->name('products.show');
        // Cộng đồng công thức: staff + admin. Duyệt/từ chối bài chờ duyệt, ẩn bài đã đăng; xử lý báo cáo bài/bình luận.
        Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
        Route::get('/posts/{id}', [PostController::class, 'show'])->where('id', '[1-9][0-9]{0,17}')->name('posts.show');
        Route::patch('/posts/{id}/approve', [PostController::class, 'approve'])->where('id', '[1-9][0-9]{0,17}')->name('posts.approve');
        Route::patch('/posts/{id}/reject', [PostController::class, 'reject'])->where('id', '[1-9][0-9]{0,17}')->name('posts.reject');
        Route::patch('/posts/{id}/hide', [PostController::class, 'hide'])->where('id', '[1-9][0-9]{0,17}')->name('posts.hide');
        Route::get('/post-reports', [PostReportController::class, 'index'])->name('post-reports.index');
        Route::patch('/post-reports/{id}', [PostReportController::class, 'update'])->where('id', '[1-9][0-9]{0,17}')->name('post-reports.update');
        Route::middleware('role:admin')->group(function () {
            Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::delete('/products/bulk', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
            Route::patch('/products/bulk/visibility', [ProductController::class, 'bulkHide'])->name('products.bulk-visibility');
            Route::delete('/batches/bulk', [BatchController::class, 'bulkArchive'])->name('batches.bulk-archive');
            Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->where('product', '[1-9][0-9]{0,17}')->name('products.edit');
            Route::put('/products/{product}', [ProductController::class, 'update'])->where('product', '[1-9][0-9]{0,17}')->name('products.update');
            Route::delete('/products/{product}', [ProductController::class, 'destroy'])->where('product', '[1-9][0-9]{0,17}')->name('products.destroy');
            Route::patch('/products/{product}/visibility', [ProductController::class, 'visibility'])->where('product', '[1-9][0-9]{0,17}')->name('products.visibility');
            Route::patch('/products/{product}/restore', [ProductController::class, 'restore'])->where('product', '[1-9][0-9]{0,17}')->name('products.restore');
            // Danh mục + ảnh: chỉ admin, kể cả GET.
            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->where('category', '[1-9][0-9]{0,17}')->name('categories.edit');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->where('category', '[1-9][0-9]{0,17}')->name('categories.update');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->where('category', '[1-9][0-9]{0,17}')->name('categories.destroy');
            Route::patch('/categories/{category}/visibility', [CategoryController::class, 'visibility'])->where('category', '[1-9][0-9]{0,17}')->name('categories.visibility');
            Route::patch('/categories/{category}/restore', [CategoryController::class, 'restore'])->where('category', '[1-9][0-9]{0,17}')->name('categories.restore');
            // Tài khoản: chỉ admin, kể cả GET. Chỉ sửa được nhân viên/shipper; không tạo admin.
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->where('user', '[1-9][0-9]{0,17}')->name('users.edit');
            Route::patch('/users/{user}', [UserController::class, 'update'])->where('user', '[1-9][0-9]{0,17}')->name('users.update');
            Route::patch('/users/{user}/lock', [UserController::class, 'lock'])->where('user', '[1-9][0-9]{0,17}')->name('users.lock');
            Route::patch('/users/{user}/unlock', [UserController::class, 'unlock'])->where('user', '[1-9][0-9]{0,17}')->name('users.unlock');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->where('user', '[1-9][0-9]{0,17}')->name('users.destroy');
            Route::post('/users/cleanups/retry', [UserController::class, 'retryCleanup'])->middleware('throttle:6,1')->name('users.cleanups.retry');
            Route::post('/users/{user}/invite', [UserController::class, 'invite'])->where('user', '[1-9][0-9]{0,17}')->middleware('throttle:10,1')->name('users.invite'); // gửi lại lời mời
            // Cấu hình hệ thống: chỉ admin, kể cả GET.
            Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');

            Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
            // Mã giảm giá: chỉ admin, kể cả GET. Xóa thật chỉ khi chưa có đơn/lượt dùng tham chiếu.
            Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
            Route::get('/coupons/create', [CouponController::class, 'create'])->name('coupons.create');
            Route::post('/coupons', [CouponController::class, 'store'])->name('coupons.store');
            Route::get('/coupons/{coupon}/edit', [CouponController::class, 'edit'])->where('coupon', '[1-9][0-9]{0,17}')->name('coupons.edit');
            Route::put('/coupons/{coupon}', [CouponController::class, 'update'])->where('coupon', '[1-9][0-9]{0,17}')->name('coupons.update');
            Route::patch('/coupons/{coupon}/visibility', [CouponController::class, 'visibility'])->where('coupon', '[1-9][0-9]{0,17}')->name('coupons.visibility');
            Route::delete('/coupons/{coupon}', [CouponController::class, 'destroy'])->where('coupon', '[1-9][0-9]{0,17}')->name('coupons.destroy');
            // Banner trang chủ: chỉ admin, kể cả GET. {index} = vị trí 0–4 trong settings.home_banners.
            Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
            Route::get('/banners/create', [BannerController::class, 'create'])->name('banners.create');
            Route::post('/banners', [BannerController::class, 'store'])->name('banners.store');
            Route::get('/banners/{index}/edit', [BannerController::class, 'edit'])->where('index', '[0-4]')->name('banners.edit');
            Route::put('/banners/{index}', [BannerController::class, 'update'])->where('index', '[0-4]')->name('banners.update');
            Route::patch('/banners/{index}/toggle', [BannerController::class, 'toggle'])->where('index', '[0-4]')->name('banners.toggle');
            Route::patch('/banners/{index}/move', [BannerController::class, 'move'])->where('index', '[0-4]')->name('banners.move');
            Route::delete('/banners/{index}', [BannerController::class, 'destroy'])->where('index', '[0-4]')->name('banners.destroy');
            // Báo cáo đánh giá: chỉ admin. Bỏ qua báo cáo hoặc ẩn đánh giá; không xóa, không khôi phục.
            Route::get('/review-reports', [ReviewReportController::class, 'index'])->name('review-reports.index');
            // PATCH /review-reports/{id} {action: dismiss|hide}.
            Route::patch('/review-reports/{report}', [ReviewReportController::class, 'update'])->where('report', '[1-9][0-9]{0,17}')->name('review-reports.update');
            // Minigame: chỉ admin, kể cả GET.
            Route::prefix('minigame')->name('minigame.')->controller(MinigameController::class)->group(function () {
                $game = 'lucky_spin|ingredient_quiz';
                $id = '[1-9][0-9]{0,17}';
                Route::get('/', 'index')->name('index');
                Route::patch('/center', 'center')->name('center');
                Route::patch('/games/{game}', 'updateGame')->where('game', $game)->name('games.update');
                Route::put('/budgets', 'saveBudget')->name('budgets.save');
                Route::get('/games/{game}/prizes/create', 'createPrize')->where('game', $game)->name('prizes.create');
                Route::post('/games/{game}/prizes', 'storePrize')->where('game', $game)->name('prizes.store');
                Route::get('/games/{game}/prizes/{prize}/edit', 'editPrize')->where(['game' => $game, 'prize' => $id])->name('prizes.edit');
                Route::put('/games/{game}/prizes/{prize}', 'updatePrize')->where(['game' => $game, 'prize' => $id])->name('prizes.update');
                Route::delete('/games/{game}/prizes/{prize}', 'destroyPrize')->where(['game' => $game, 'prize' => $id])->name('prizes.destroy');
                Route::get('/questions', 'questions')->name('questions');
                Route::get('/questions/create', 'createQuestion')->name('questions.create');
                Route::post('/questions', 'storeQuestion')->name('questions.store');
                Route::get('/questions/{question}/edit', 'editQuestion')->where('question', $id)->name('questions.edit');
                Route::put('/questions/{question}', 'updateQuestion')->where('question', $id)->name('questions.update');
                Route::delete('/questions/{question}', 'destroyQuestion')->where('question', $id)->name('questions.destroy');
                Route::get('/attempts', 'attempts')->name('attempts');
            });
        });
        Route::view('/chat', 'admin.chat')->name('chat');
        // Ảnh chat hỗ trợ, có CSRF của nhóm web.
        Route::post('/chat/images', [ChatImageController::class, 'store'])->middleware('throttle:10,1,admin-chat-image')->name('chat.images');
        // Hồ sơ của CHÍNH người đăng nhập (không có id trong URL), staff và admin như nhau.
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/avatar', [ProfileController::class, 'avatar'])->middleware('throttle:5,1,admin-profile-avatar')->name('profile.avatar');
    });
});
