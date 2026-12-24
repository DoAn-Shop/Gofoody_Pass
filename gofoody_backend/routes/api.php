<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\FirebaseController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MinigameController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\SepayController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\ShipperOrderController;
use App\Http\Controllers\Api\V1\ShippingController;
use App\Http\Controllers\Api\V1\SupportChatController;
use App\Http\Controllers\Api\V1\SupportRequestController;
use Illuminate\Support\Facades\Route;

// Tiền tố /api/v1 đặt trong bootstrap/app.php (apiPrefix); nhóm api đã có throttle:api.

Route::get('/settings/public', [SettingController::class, 'publicSettings']);

Route::get('/home', [HomeController::class, 'index']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/products', [ProductController::class, 'index']);
// id tối đa 18 chữ số (< PHP_INT_MAX), không số 0 đầu: sai định dạng → 404 thay vì TypeError 500
Route::get('/products/{id}', [ProductController::class, 'show'])->where('id', '[1-9][0-9]{0,17}');
Route::get('/products/{id}/reviews', [ReviewController::class, 'index'])->where('id', '[1-9][0-9]{0,17}');

Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{id}', [PostController::class, 'show'])->where('id', '[1-9][0-9]{0,17}');
Route::get('/posts/{id}/comments', [PostController::class, 'comments'])->where('id', '[1-9][0-9]{0,17}');

Route::post('/payments/sepay/webhook', [SepayController::class, 'webhook'])->middleware('throttle:60,1,sepay-hook');
Route::get('/payments/vnpay/ipn', [PaymentController::class, 'ipn']);
Route::get('/payments/vnpay/return', [PaymentController::class, 'returnPage']);

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:google-login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [MeController::class, 'show']);
    // Shipper sửa được name/phone; các trường khác bị UpdateProfileRequest từ chối 422.
    Route::put('/me', [MeController::class, 'update'])->middleware('role:customer,shipper');
    // Hạng VIP của khách.
    Route::get('/me/membership', [MeController::class, 'membership'])->middleware('role:customer');
    Route::put('/me/password', [MeController::class, 'updatePassword'])->middleware('role:customer,shipper');
    // Thêm trần 5 lần/phút/user để không tốn quota Cloudinary.
    Route::post('/me/avatar', [MeController::class, 'updateAvatar'])->middleware(['role:customer,shipper', 'throttle:5,1']);
    // Token FCM của thiết bị. App gọi khi đăng nhập/khôi phục phiên và khi token đổi. Prefix riêng.
    Route::put('/me/fcm-token', [MeController::class, 'updateFcmToken'])->middleware(['role:customer', 'throttle:10,1,fcm-token']);
    // Gỡ có điều kiện token của thiết bị này (body fcm_token), cùng trần với PUT.
    Route::delete('/me/fcm-token', [MeController::class, 'detachFcmToken'])->middleware(['role:customer', 'throttle:10,1,fcm-token']);

    Route::middleware('role:customer')->group(function () {
        // Tham khảo trước khi đặt; POST /orders tự kiểm lại. Trần 10 lần/phút/tài khoản, bộ đếm riêng: chống dò mã.
        Route::post('/coupons/validate', [CouponController::class, 'check'])->middleware('throttle:10,1,coupon-validate');
        // Kho mã công khai: chỉ đọc, dùng throttle:api chung, không đụng bộ đếm coupon-check.
        Route::get('/coupons', [CouponController::class, 'index']);

        // Trung tâm Minigame. Ghi có bộ đếm riêng 10/phút: chặn bấm dồn/script; trùng lượt đã chặn ở DB.
        Route::get('/minigame', [MinigameController::class, 'index']);
        Route::get('/minigame/rewards', [MinigameController::class, 'rewards']);
        Route::middleware('throttle:10,1,minigame')->group(function () {
            Route::post('/minigame/lucky-spin/spins', [MinigameController::class, 'spin']);
            Route::post('/minigame/ingredient-quiz/attempts', [MinigameController::class, 'startQuiz']);
            Route::post('/minigame/ingredient-quiz/attempts/{id}/submit', [MinigameController::class, 'submitQuiz'])->where('id', '[1-9][0-9]{0,17}');
        });
        Route::get('/minigame/ingredient-quiz/attempts/{id}', [MinigameController::class, 'showQuiz'])->where('id', '[1-9][0-9]{0,17}');

        Route::get('/favorites', [FavoriteController::class, 'index']);
        Route::post('/favorites/{productId}', [FavoriteController::class, 'store'])->where('productId', '[1-9][0-9]{0,17}');
        Route::delete('/favorites/{productId}', [FavoriteController::class, 'destroy'])->where('productId', '[1-9][0-9]{0,17}');

        // Giỏ hàng
        Route::get('/cart', [CartController::class, 'show']);
        Route::post('/cart/items', [CartController::class, 'store']);
        Route::post('/cart/items/bulk', [CartController::class, 'storeMany']);
        Route::put('/cart/items/{id}', [CartController::class, 'update'])->where('id', '[1-9][0-9]{0,17}');
        Route::delete('/cart/items/{id}', [CartController::class, 'destroy'])->where('id', '[1-9][0-9]{0,17}');

        // Địa chỉ + phí giao hàng
        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::put('/addresses/{id}', [AddressController::class, 'update'])->where('id', '[1-9][0-9]{0,17}');
        Route::delete('/addresses/{id}', [AddressController::class, 'destroy'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/shipping/quote', [ShippingController::class, 'quote']);

        // Đặt đơn. POST /orders thêm trần 10 lần/phút/user; preview dùng limiter api chung.
        Route::post('/orders/preview', [OrderController::class, 'preview']);
        Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
        // Lịch sử, chi tiết, hủy đơn; limiter api chung.
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{id}', [OrderController::class, 'show'])->where('id', '[1-9][0-9]{0,17}');
        // QR đơn: token 32 hex; sai dạng → không khớp route → 404. "qr" không khớp regex id nên không đụng /orders/{id}.
        Route::get('/orders/qr/{token}', [OrderController::class, 'resolveQr'])->where('token', '[0-9a-f]{32}')->middleware('throttle:20,1,order-qr');
        Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/orders/{id}/confirm-received', [OrderController::class, 'confirmReceived'])->where('id', '[1-9][0-9]{0,17}');

        // Đánh giá + báo cáo. Trần 10 lần/phút/user cho mỗi nhóm, prefix riêng; trùng dữ liệu chặn ở service + UNIQUE.
        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1,review-write');
        Route::put('/reviews/{id}', [ReviewController::class, 'update'])->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:10,1,review-write');
        Route::post('/reviews/{id}/report', [ReviewController::class, 'report'])->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:10,1,review-report');

        // Cộng đồng. Chủ bài: mọi trạng thái; người khác → 404. Sửa bằng POST + _method=PUT (multipart có ảnh).
        Route::get('/posts/mine', [PostController::class, 'mine']);
        Route::get('/posts/mine/{id}', [PostController::class, 'showMine'])->where('id', '[1-9][0-9]{0,17}');
        Route::middleware('throttle:10,1,post-write')->group(function () {
            Route::post('/posts', [PostController::class, 'store']);
            Route::put('/posts/{id}', [PostController::class, 'update'])->where('id', '[1-9][0-9]{0,17}');
            Route::delete('/posts/{id}', [PostController::class, 'destroy'])->where('id', '[1-9][0-9]{0,17}');
        });
        Route::middleware('throttle:30,1,post-like')->group(function () {
            Route::post('/posts/{id}/like', [PostController::class, 'like'])->where('id', '[1-9][0-9]{0,17}');
            Route::delete('/posts/{id}/like', [PostController::class, 'unlike'])->where('id', '[1-9][0-9]{0,17}');
        });
        Route::middleware('throttle:10,1,post-comment')->group(function () {
            Route::post('/posts/{id}/comments', [PostController::class, 'storeComment'])->where('id', '[1-9][0-9]{0,17}');
            Route::delete('/posts/{id}/comments/{commentId}', [PostController::class, 'destroyComment'])->where(['id' => '[1-9][0-9]{0,17}', 'commentId' => '[1-9][0-9]{0,17}']);
        });
        Route::middleware('throttle:10,1,post-report')->group(function () {
            Route::post('/posts/{id}/report', [PostController::class, 'report'])->where('id', '[1-9][0-9]{0,17}');
            Route::post('/posts/{id}/comments/{commentId}/report', [PostController::class, 'reportComment'])->where(['id' => '[1-9][0-9]{0,17}', 'commentId' => '[1-9][0-9]{0,17}']);
        });

        // Yêu cầu hỗ trợ. Trần 10 lần/phút/user, prefix riêng.
        Route::post('/orders/{id}/support-requests', [SupportRequestController::class, 'store'])->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:10,1,support-create');
        Route::get('/support-requests', [SupportRequestController::class, 'index']);
        Route::get('/support-requests/{id}', [SupportRequestController::class, 'show'])->where('id', '[1-9][0-9]{0,17}');

        // Thông báo trong app. Chỉ dữ liệu của chính khách.
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->where('id', '[1-9][0-9]{0,17}');

        // VNPay. Prefix riêng để không chung bộ đếm 10/phút với POST /orders.
        Route::post('/payments/sepay/create', [SepayController::class, 'create'])->middleware('throttle:10,1,sepay-create');
        Route::post('/payments/vnpay/create', [PaymentController::class, 'create'])->middleware('throttle:10,1,vnpay-create');
        Route::get('/orders/{id}/payment-status', [OrderController::class, 'paymentStatus'])->where('id', '[1-9][0-9]{0,17}');

        // OTP giao hàng
        Route::get('/orders/{id}/delivery-otp', [OrderController::class, 'deliveryOtp'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/orders/{id}/delivery-otp/regenerate', [OrderController::class, 'regenerateOtp'])->where('id', '[1-9][0-9]{0,17}');

        // Chatbot "Hỏi bếp AI". Hạn mức gửi tin 10/phút + 50/ngày, tạo hội thoại 5/phút + 20/ngày nằm trong
        // ChatbotService (không dùng throttle: retry cùng client_request_id không được tính thêm lượt).
        Route::get('/ai/conversations', [AiController::class, 'index']);
        Route::post('/ai/conversations', [AiController::class, 'store']);
        Route::get('/ai/conversations/{id}/messages', [AiController::class, 'messages'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/ai/conversations/{id}/messages', [AiController::class, 'send'])->where('id', '[1-9][0-9]{0,17}');

        // Chat cửa hàng Firestore: custom token. Trần 10 lần/phút/user, prefix riêng.
        Route::post('/firebase/token', [FirebaseController::class, 'token'])->middleware('throttle:10,1,firebase-token');
        // Ảnh chat hỗ trợ: upload qua Laravel, client ghi URL vào tin Firestore.
        Route::post('/support-chat/images', [SupportChatController::class, 'uploadImage'])->middleware('throttle:10,1,chat-image');
    });

    // Shipper. verify-otp thêm trần 10 lần/phút/user (khóa 5 lần sai nằm ở service).
    Route::middleware('role:shipper')->prefix('shipper')->group(function () {
        Route::get('/orders', [ShipperOrderController::class, 'index']);
        Route::get('/orders/{id}', [ShipperOrderController::class, 'show'])->where('id', '[1-9][0-9]{0,17}');
        Route::get('/orders/qr/{token}', [ShipperOrderController::class, 'resolveQr'])->where('token', '[0-9a-f]{32}')->middleware('throttle:20,1,order-qr');
        Route::post('/orders/{id}/pick-up', [ShipperOrderController::class, 'pickUp'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/orders/{id}/start-delivery', [ShipperOrderController::class, 'startDelivery'])->where('id', '[1-9][0-9]{0,17}');
        Route::post('/orders/{id}/verify-otp', [ShipperOrderController::class, 'verifyOtp'])->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:10,1,verify-otp');
        Route::post('/orders/{id}/fail', [ShipperOrderController::class, 'fail'])->where('id', '[1-9][0-9]{0,17}');
    });
});
