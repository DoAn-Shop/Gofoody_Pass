<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdateAvatarRequest;
use App\Http\Requests\Api\V1\Me\UpdateFcmTokenRequest;
use App\Http\Requests\Api\V1\Me\UpdatePasswordRequest;
use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Account\AccountService;
use App\Services\Vip\VipService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Tài khoản của người đang đăng nhập. Quyền từng route xem routes/api.php.
class MeController extends Controller
{
    public function __construct(private readonly AccountService $account) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()));
    }

    // GET /me/membership: hạng VIP, chi tiêu hợp lệ, ngưỡng và tiến độ lên hạng; tính từ lịch sử đơn mỗi lần gọi.
    public function membership(Request $request, VipService $vip): JsonResponse
    {
        return ApiResponse::success($vip->summary($request->user()));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->account->updateProfile($request->user(), $request->safe()->only(['name', 'phone', 'customer_type', 'locale', 'birth_date', 'personal_address']));

        return ApiResponse::success(new UserResource($user), __('api.me.updated'));
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $this->account->changePassword($request->user(), $request->validated('password'));

        return ApiResponse::success(message: __('api.me.password_changed'));
    }

    public function updateAvatar(UpdateAvatarRequest $request): JsonResponse
    {
        $url = $this->account->updateAvatar($request->user(), $request->file('avatar'));

        return ApiResponse::success(['avatar_url' => $url], __('api.me.avatar_updated'));
    }

    // Không trả lại token trong response (fcm_token là trường ẩn).
    public function updateFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        $user = $request->user();
        $token = $request->validated('fcm_token');
        $this->account->updateFcmToken($user, $token, ...$this->installation($request));

        // 200 không còn ngầm hiểu là đã gắn; `registered` = token này đang gắn với chính tài khoản này.
        return ApiResponse::success(['registered' => $this->account->fcmAttached($user, $token)], __('api.me.fcm_token_updated'));
    }

    // DELETE /me/fcm-token: gỡ token của thiết bị này khỏi chính tài khoản đang đăng nhập, chỉ khi còn khớp
    // (token đăng ký sau, hoặc đã chuyển sang tài khoản khác, không bị đụng). Luôn cùng một phản hồi: không lộ token có khớp/thuộc ai.
    public function detachFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        $user = $request->user();
        $token = $request->validated('fcm_token');
        $this->account->revokeFcmToken($user, $token, ...$this->installation($request));

        // `detached` = sau lệnh, token này KHÔNG còn gắn với chính tài khoản này (gỡ xong hoặc vốn không gắn).
        // Lệnh bị bỏ vì seq cũ mà token vẫn gắn → false: app không được coi là đã gỡ (cổng chuyển phiên fail-closed).
        return ApiResponse::success(['detached' => ! $this->account->fcmAttached($user, $token)], __('api.me.fcm_token_detached'));
    }

    // [installation_id, seq, secret] hoặc [null, null, null] (app cũ). Áp dụng/bỏ qua không trả về app; chỉ trạng thái cuối
    // của chính tài khoản người gọi (registered/detached).
    private function installation(UpdateFcmTokenRequest $request): array
    {
        $installation = $request->validated('installation_id');

        return $installation === null ? [null, null, null]
            : [$installation, (int) $request->validated('seq'), $request->validated('installation_secret')];
    }
}
