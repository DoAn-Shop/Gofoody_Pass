<?php

namespace App\Services\Delivery;

use App\Enums\AssignmentStatus;
use App\Exceptions\BusinessException;
use App\Models\DeliveryOtp;
use App\Models\Order;
use App\Services\Settings\SettingService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

// OTP giao hàng. DB chỉ có hash (so khớp) + bản mã hóa APP_KEY (hiện cho chủ đơn).
// Mã thô không vào log, exception hay response nào ngoài GET delivery-otp của chủ đơn.
// Mọi hàm ghi được gọi trong transaction đã khóa dòng đơn (thứ tự khóa orders → delivery_otps).
class DeliveryOtpService
{
    public function __construct(private readonly SettingService $settings) {}

    // Thu hồi mã đang dùng (nếu có) rồi tạo mã mới.
    public function generate(Order $order): void
    {
        $this->revoke($order);
        $code = sprintf('%06d', random_int(0, 999999));
        $order->deliveryOtps()->create([
            'code_hash' => Hash::make($code),
            'code_encrypted' => Crypt::encryptString($code),
            'expires_at' => now()->addMinutes($this->settings->values(['otp_ttl_minutes'])['otp_ttl_minutes']),
        ]);
    }

    // Tạo lại mã mới / giao thất bại.
    public function revoke(Order $order): void
    {
        $order->deliveryOtps()->whereNull('verified_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** @return array{otp: string, expires_at: string, attempts_left: int, locked_until: ?string, regenerations_left: int} */
    public function reveal(Order $order): array
    {
        $otp = $this->current($order) ?? throw new BusinessException('OTP_EXPIRED', 410);
        $max = $this->settings->values(['otp_max_attempts'])['otp_max_attempts'];
        $locked = (bool) $otp->locked_until?->isFuture();

        return [
            'otp' => Crypt::decryptString($otp->code_encrypted),
            'expires_at' => $otp->expires_at->toIso8601String(),
            // Hết khóa thì lần nhập sau được đặt lại số lần sai.
            'attempts_left' => $locked ? 0 : ($otp->locked_until ? $max : max(0, $max - $otp->attempts)),
            'locked_until' => $locked ? $otp->locked_until->toIso8601String() : null,
            'regenerations_left' => $this->regenerationsLeft($order),
        ];
    }

    // Đếm theo lượt giao: mã tạo từ lúc có assignment active hiện tại, trừ mã đầu tiên của start-delivery.
    // shortcut: so created_at theo giây, mã của lượt trước trùng đúng giây phân công lại thì bị đếm nhầm; thực tế fail → giao lại cách nhau nhiều giây.
    public function regenerationsLeft(Order $order): int
    {
        $since = $order->deliveryAssignments()->where('status', AssignmentStatus::Active)->value('created_at');
        $created = $since ? $order->deliveryOtps()->where('created_at', '>=', $since)->count() : 0;

        return max(0, config('gofoody.otp.max_regenerations') - max(0, $created - 1));
    }

    // null = đúng mã (đã ghi verified_at). Lỗi được TRẢ VỀ để bên gọi ném sau commit: ném trong transaction sẽ rollback attempts++.
    public function verify(Order $order, string $code): ?BusinessException
    {
        $otp = $order->deliveryOtps()->whereNull('verified_at')->whereNull('revoked_at')->latest('id')->lockForUpdate()->first();
        if (! $otp) {
            return new BusinessException('OTP_EXPIRED', 410);
        }
        if ($otp->locked_until?->isFuture()) {
            return new BusinessException('OTP_LOCKED', 423, errors: ['locked_until' => $otp->locked_until->toIso8601String()]);
        }
        if ($otp->locked_until) {
            $otp->forceFill(['attempts' => 0, 'locked_until' => null]); // hết khóa → đặt lại số lần sai
        }
        if ($otp->expires_at->isPast()) {
            $otp->save();

            return new BusinessException('OTP_EXPIRED', 410);
        }

        $s = $this->settings->values(['otp_max_attempts', 'otp_lock_minutes']);
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->attempts++;
            if ($otp->attempts >= $s['otp_max_attempts']) {
                $otp->locked_until = now()->addMinutes($s['otp_lock_minutes']);
                $otp->save();
                // Chưa gửi thông báo cho staff khi OTP bị khóa.
                Log::info('OTP giao hàng bị khóa', ['order_id' => $order->id, 'locked_until' => $otp->locked_until->toIso8601String()]);

                return new BusinessException('OTP_LOCKED', 423, errors: ['locked_until' => $otp->locked_until->toIso8601String()]);
            }
            $otp->save();

            return new BusinessException('OTP_INVALID', 422, errors: ['remaining_attempts' => $s['otp_max_attempts'] - $otp->attempts]);
        }

        $otp->forceFill(['verified_at' => now()])->save();

        return null;
    }

    private function current(Order $order): ?DeliveryOtp
    {
        return $order->deliveryOtps()->whereNull('verified_at')->whereNull('revoked_at')->latest('id')->first();
    }
}
