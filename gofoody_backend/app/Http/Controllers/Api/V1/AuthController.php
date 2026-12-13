<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\GoogleLoginRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Account\AccountService;
use App\Services\Auth\AuthService;
use App\Services\Auth\PasswordResetService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->auth->register(
            $request->safe()->only(['name', 'email', 'phone', 'password', 'customer_type']),
            $request->validated('device_name'),
        );

        return ApiResponse::success(self::tokenPayload($result), __('api.auth.registered'), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login($request->validated('login'), $request->validated('password'), $request->validated('device_name'));

        return ApiResponse::success(self::tokenPayload($result), __('api.auth.logged_in'));
    }

    public function google(GoogleLoginRequest $request): JsonResponse
    {
        $result = $this->auth->loginWithGoogle(
            $request->validated('id_token'),
            $request->validated('password'),
            $request->validated('device_name'),
        );

        return ApiResponse::success(self::tokenPayload($result), __('api.auth.logged_in'));
    }

    // Chỉ thu hồi token đang dùng; token trên thiết bị khác vẫn còn.
    // fcm_token tùy chọn: gỡ nếu khớp token đang lưu. Không validate cứng để đăng xuất không bao giờ bị 422;
    // app cũ không gửi trường này vẫn chạy như trước.
    public function logout(Request $request, AccountService $account): JsonResponse
    {
        $fcmToken = $request->input('fcm_token');
        if (is_string($fcmToken) && $fcmToken !== '' && strlen($fcmToken) <= 255) {
            // App mới gửi kèm thứ tự bản cài → lệnh đăng xuất đến muộn không gỡ được đăng ký mới hơn của cùng
            // tài khoản (A đăng xuất → A đăng nhập lại cùng token). Sai dạng → bỏ phần gỡ (không 422, không đoán).
            $installation = $request->input('installation_id');
            $secret = $request->input('installation_secret');
            $seq = filter_var($request->input('seq'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9007199254740991]]);
            if ($installation === null) {
                $account->revokeFcmToken($request->user(), $fcmToken);
            } elseif (is_string($installation) && \Illuminate\Support\Str::isUuid($installation)
                && is_string($secret) && preg_match('/^[0-9a-f]{64}$/', $secret) === 1 && $seq !== false) {
                $account->revokeFcmToken($request->user(), $fcmToken, $installation, $seq, $secret);
            }
        }
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(message: __('api.auth.logged_out'));
    }

    // Luôn cùng một câu trả lời dù email có tồn tại hay không.
    public function forgotPassword(ForgotPasswordRequest $request, PasswordResetService $reset): JsonResponse
    {
        $reset->sendCode($request->validated('email'));

        return ApiResponse::success(message: __('api.auth.reset_code_sent'));
    }

    public function resetPassword(ResetPasswordRequest $request, PasswordResetService $reset): JsonResponse
    {
        $reset->reset($request->validated('email'), $request->validated('code'), $request->validated('password'));

        return ApiResponse::success(message: __('api.auth.password_reset'));
    }

    private static function tokenPayload(array $result): array
    {
        return ['token' => $result['token'], 'user' => new UserResource($result['user'])];
    }
}
