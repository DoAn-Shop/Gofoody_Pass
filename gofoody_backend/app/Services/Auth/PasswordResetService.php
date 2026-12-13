<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Mail\PasswordResetCodeMail;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\Account\AccountSecuritySync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

// Quên mật khẩu (app): mã 6 số lưu hash, hiệu lực 5 phút, tối đa 5 lần sai; chỉ mã mới nhất có hiệu lực.
class PasswordResetService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly AccountSecuritySync $security) {}

    // Không tồn tại, bị khóa, staff/admin → không gửi gì; controller luôn trả cùng một câu.
    public function sendCode(string $email): void
    {
        $user = $this->findEligibleUser($email);
        if (! $user) {
            // Hash giả cho thời gian phản hồi tương đương nhánh có gửi mã (giống DUMMY_HASH khi đăng nhập).
            Hash::make(bin2hex(random_bytes(8)));

            return;
        }

        $code = sprintf('%06d', random_int(0, 999999));
        PasswordResetCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        // Qua queue: thời gian phản hồi và lỗi SMTP không lộ email nào tồn tại.
        Mail::to($user)->locale($user->locale)->queue(new PasswordResetCodeMail($code));
    }

    public function reset(string $email, string $code, string $password): void
    {
        // Transaction chỉ trả kết quả, exception ném sau commit: ném bên trong sẽ rollback attempts++ → đoán mã không giới hạn.
        $remaining = DB::transaction(function () use ($email, $code, $password) {
            $user = $this->findEligibleUser($email);
            $record = $user
                ? PasswordResetCode::where('user_id', $user->id)->latest('id')->lockForUpdate()->first()
                : null;

            if (! $record || $record->used_at || $record->expires_at->isPast() || $record->attempts >= self::MAX_ATTEMPTS) {
                return null;
            }

            if (! Hash::check($code, $record->code_hash)) {
                $record->attempts++;
                $record->save();

                return self::MAX_ATTEMPTS - $record->attempts;
            }

            $record->used_at = now();
            $record->save();
            $user->password = $password;
            $user->fcm_token = null; // reset thu hồi mọi phiên, kể cả push
            $user->save();
            $user->tokens()->delete();
            $this->security->record($user, revoke: true); // authz mới + thu hồi Firebase qua outbox, sau commit

            return true;
        });

        if ($remaining === null) {
            throw new BusinessException('OTP_EXPIRED', 410);
        }
        if ($remaining !== true) {
            throw new BusinessException('OTP_INVALID', 422, errors: ['remaining_attempts' => $remaining]);
        }
    }

    // Chỉ tài khoản app (customer, shipper) đang hoạt động; staff/admin đổi mật khẩu qua admin.
    // Shipper đang chờ lời mời chỉ kích hoạt bằng liên kết mời, không bằng OTP (lọc ở PHP để không phụ thuộc cột khi chưa migrate).
    private function findEligibleUser(string $email): ?User
    {
        $user = User::where('email', $email)
            ->whereIn('role', [UserRole::Customer, UserRole::Shipper])
            ->where('status', UserStatus::Active)
            ->first();

        return $user?->invitation_pending_at === null ? $user : null;
    }
}
