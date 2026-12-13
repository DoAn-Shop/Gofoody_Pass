<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\AccountLinkMail;
use App\Models\User;
use App\Services\Account\AdminUserService;
use App\Services\Account\AccountSecuritySync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

// Quên mật khẩu Admin/Staff + mời Staff/Shipper: liên kết ký bằng APP_KEY (signed URL có hạn), không lưu token.
// Dùng một lần nhờ "fp" = HMAC theo mục đích + hash mật khẩu hiện tại: đặt mật khẩu xong (hoặc admin gửi lại lời mời) thì mọi liên kết cũ hết hiệu lực.
// Mục đích nằm trong cả đường dẫn (chữ ký) lẫn fp nên liên kết đặt lại không dùng được làm lời mời và ngược lại.
class AccountLinkService
{
    public const RESET = 'reset';

    public const INVITE = 'invite';

    private const RULES = [
        self::RESET => ['route' => 'admin.password.reset', 'minutes' => 5, 'roles' => [UserRole::Admin, UserRole::Staff]],
        self::INVITE => ['route' => 'admin.invitation.show', 'minutes' => 1440, 'roles' => [UserRole::Staff, UserRole::Shipper]],
    ];

    public function __construct(private readonly AdminUserService $users, private readonly AccountSecuritySync $security) {}

    public static function minutes(string $purpose): int
    {
        return self::RULES[$purpose]['minutes'];
    }

    // Ký đường dẫn tương đối rồi ghép APP_URL: host trong thư không lấy từ Host header của request (quên mật khẩu do khách vãng lai kích hoạt,
    // Host giả sẽ biến liên kết thành đường dẫn tới máy kẻ tấn công). Controller kiểm chữ ký với absolute: false cho khớp.
    public function url(User $user, string $purpose): string
    {
        return rtrim((string) config('app.url'), '/').URL::temporarySignedRoute(self::RULES[$purpose]['route'],
            now()->addMinutes(self::minutes($purpose)), ['user' => $user->id, 'fp' => $this->fingerprint($user, $purpose)], absolute: false);
    }

    // Chữ ký/hạn đã được controller kiểm. Trả null nếu tài khoản không còn đúng vai trò, bị khóa, xóa mềm hay liên kết đã dùng.
    public function find(int $id, string $fp, string $purpose): ?User
    {
        $user = User::find($id);

        return $user && $this->usable($user, $fp, $purpose) ? $user : null;
    }

    // Khóa dòng user rồi mới so fp: hai lượt gửi cùng lúc chỉ một lượt thành công (lượt sau thấy hash mật khẩu đã đổi).
    // Không đổi status: tài khoản bị khóa không tự mở khóa (usable() đã loại).
    public function complete(int $id, string $fp, string $purpose, string $password): ?User
    {
        return DB::transaction(function () use ($id, $fp, $purpose, $password) {
            $user = User::lockForUpdate()->find($id);
            if (! $user || ! $this->usable($user, $fp, $purpose)) {
                return null;
            }
            $user->password = $password; // cast 'hashed'
            $user->invitation_pending_at = null; // nhận lời mời xong mới là tài khoản thường (đăng nhập, quên mật khẩu)
            $user->setRememberToken(Str::random(60));
            $user->save();
            $this->users->revokeSessions($user); // thu hồi phiên web, token Sanctum, FCM của mật khẩu cũ
            if ($purpose === self::RESET) {
                $this->security->record($user, revoke: true); // chỉ đặt lại mật khẩu; nhận lời mời chưa từng có phiên Firebase
            }

            return $user;
        });
    }

    // Chỉ Admin/Staff đang hoạt động. Không có tài khoản phù hợp thì im lặng; controller luôn trả cùng một câu.
    // Gửi sau khi đã trả response (defer): không cần queue worker, thời gian phản hồi và lỗi SMTP không lộ email nào tồn tại.
    public function sendResetLink(string $email): void
    {
        $user = User::where('email', $email)->whereIn('role', self::RULES[self::RESET]['roles'])->where('status', UserStatus::Active)->first();
        if (! $user || $user->invitation_pending_at !== null) { // chờ lời mời: chỉ kích hoạt bằng liên kết mời (24 giờ)
            return;
        }
        $url = $this->url($user, self::RESET);
        defer(fn () => $this->send($user, self::RESET, $url));
    }

    // Lời mời gửi đồng bộ để admin biết ngay gửi được hay không (không báo "đã gửi" khi thất bại).
    public function sendInvitation(User $user): bool
    {
        return $this->send($user, self::INVITE, $this->url($user, self::INVITE));
    }

    private function send(User $user, string $purpose, string $url): bool
    {
        try {
            Mail::to($user)->locale($user->locale)->send(new AccountLinkMail($purpose, $url, $user->role));

            return true;
        } catch (Throwable $e) {
            report($e); // lỗi transport không chứa nội dung thư/liên kết

            return false;
        }
    }

    private function usable(User $user, string $fp, string $purpose): bool
    {
        return $user->status === UserStatus::Active
            && in_array($user->role, self::RULES[$purpose]['roles'], true)
            && ($user->invitation_pending_at !== null) === ($purpose === self::INVITE) // mời chỉ cho tài khoản chờ; đặt lại chỉ cho tài khoản đã kích hoạt
            && hash_equals($this->fingerprint($user, $purpose), $fp);
    }

    private function fingerprint(User $user, string $purpose): string
    {
        return substr(hash_hmac('sha256', $purpose.'|'.$user->id.'|'.$user->password, config('app.key')), 0, 40);
    }
}
