<?php

namespace App\Services\Firebase;

use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

// Custom Token cho chat Firestore: uid "u_{id}", claim role lấy từ CSDL tại thời điểm cấp.
class FirebaseTokenService
{
    public const CUSTOM_TOKEN_TTL = 300;

    public static function uidFor(User $user): string
    {
        return 'u_'.$user->id;
    }

    /**
     * @return array{firebase_token: string, uid: string}
     */
    public function issueFor(User $user): array
    {
        $uid = self::uidFor($user);
        // Request đã qua middleware vẫn có thể chạy song song với khóa/đổi role/đặt lại mật khẩu.
        // Đọc lại dòng user trước khi ký (claim role theo dòng mới nhất) và sau khi ký (đổi trong lúc ký → không trả token).
        $this->ensureUnchanged($user);

        try {
            // Tài liệu authz/u_{id} phải có phiên bản hiện tại trước khi token mang `av` đó dùng được (bootstrap tài khoản cũ;
            // ghi đơn điệu nên không đè bản mới hơn). Resolve trong try: thiếu/sai service account làm lỗi ngay lúc tạo Auth, cũng phải thành 503.
            app(FirebaseAuthzPublisher::class)->publish($user->id);
            // TTL 300 s: app đổi custom token ngay khi nhận; token rò rỉ/đến muộn hết hạn sớm (không thay cho việc Rules kiểm `av`).
            $token = app(Auth::class)->createCustomToken($uid, ['role' => $user->role->value, 'av' => $user->authz_version], self::CUSTOM_TOKEN_TTL);
        } catch (Throwable $e) {
            Log::channel('integrations')->error('firebase custom token lỗi', ['uid' => $uid, 'error' => $e::class]);
            throw new BusinessException('SERVICE_UNAVAILABLE', 503);
        }

        $this->ensureUnchanged($user);

        return ['firebase_token' => $token->toString(), 'uid' => $uid];
    }

    // Thu hồi refresh token: Firebase đặt validSince = lúc gọi. ID token đã cấp vẫn dùng được tới khi hết hạn (~1 giờ) và
    // Firestore Rules không tự kiểm thu hồi: việc chặn token cũ do authz/{uid} + claim `av`; thu hồi chỉ là lớp phụ, gọi từ
    // AccountSecuritySync sau commit. Chưa có user Firebase (chưa từng mở chat) = không có gì để thu hồi.
    // Lỗi chỉ ghi log và trả false: không hoàn tác thay đổi tài khoản đã commit; Sanctum + account.active vẫn chặn API.
    public function revokeFor(User $user): bool
    {
        $uid = self::uidFor($user);

        try {
            app(Auth::class)->revokeRefreshTokens($uid);
        } catch (UserNotFound) {
            return true;
        } catch (Throwable $e) {
            Log::channel('integrations')->error('firebase revoke refresh token lỗi', ['uid' => $uid, 'error' => $e::class]);

            return false;
        }

        return true;
    }

    // Tài khoản không còn hoạt động, đổi vai trò, đổi mật khẩu, hoặc token Sanctum của request đã bị xóa (đăng xuất/thu hồi song song)
    // kể từ lúc request được xác thực → 401 như phiên đã bị thu hồi. Phiên web admin không có PersonalAccessToken: chỉ kiểm dòng user.
    private function ensureUnchanged(User $user): void
    {
        $fresh = User::query()->whereKey($user->id)->first(['id', 'role', 'status', 'password', 'authz_version']);
        $token = $user->currentAccessToken();
        if ($fresh && $user->getAttribute('authz_version') === null) {
            $user->forceFill(['authz_version' => $fresh->authz_version]); // model chưa nạp cột (vd. vừa tạo): lần đọc đầu làm mốc
        }
        if (! $fresh || $fresh->status !== UserStatus::Active || $fresh->role !== $user->role || $fresh->password !== $user->password
            || $fresh->authz_version !== $user->authz_version
            || ($token instanceof PersonalAccessToken && ! PersonalAccessToken::whereKey($token->getKey())->exists())) {
            throw new BusinessException('UNAUTHENTICATED', 401);
        }
    }
}
