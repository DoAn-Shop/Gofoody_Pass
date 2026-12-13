<?php

namespace App\Services\Minigame;

use App\Enums\CouponScope;
use App\Models\Coupon;
use App\Models\User;
use RuntimeException;

// Mã cá nhân 1 lượt, chỉ chủ sở hữu dùng được (kiểm ở CouponService::evaluate). Gọi trong transaction phát thưởng.
class PersonalCouponIssuer
{
    // Bỏ 0/O/1/I/L để khách đọc và gõ không nhầm; 31 ký tự, 10 ký tự ≈ 49 bit ngẫu nhiên.
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** @param  array{coupon_type: string, value: int, max_discount_amount: ?int, min_order_amount: int, valid_days: int}  $reward */
    public function issue(User $owner, array $reward, string $name): Coupon
    {
        $now = now();
        $coupon = new Coupon([
            'code' => $this->uniqueCode(),
            'name' => mb_substr('Minigame – '.$name, 0, 150),
            'type' => $reward['coupon_type'],
            'value' => $reward['value'],
            'max_discount_amount' => $reward['max_discount_amount'],
            'min_order_amount' => $reward['min_order_amount'],
            'starts_at' => $now,
            'ends_at' => $now->copy()->addDays($reward['valid_days']),
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'scope' => CouponScope::All,
            'category_id' => null,
            'is_active' => true,
            'is_public' => false,
            'min_tier' => null,
        ]);
        $coupon->owner_user_id = $owner->id; // không fillable: chỉ service gán
        $coupon->save();

        return $coupon;
    }

    private function uniqueCode(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $code = 'GF';
            for ($j = 0; $j < 10; $j++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (! Coupon::where('code', $code)->exists()) {
                return $code; // UNIQUE(code) vẫn chặn nếu trùng do chạy song song → transaction thử lại
            }
        }

        throw new RuntimeException('Không sinh được mã minigame duy nhất');
    }
}
