<?php

namespace App\Services\Vip;

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\VipTier;
use App\Models\Order;
use App\Models\User;
use App\Services\Settings\SettingService;
use Illuminate\Database\Query\Builder;

// Hạng VIP tính trực tiếp từ lịch sử đơn mỗi lần đọc (không cột đếm, không backfill), nên tự đúng khi đơn bị hoàn/hủy.
// Đơn hợp lệ = completed + paid (cùng điều kiện doanh thu ghi nhận trên Dashboard). Không JOIN payments.
class VipService
{
    public function __construct(private readonly SettingService $settings) {}

    /**
     * Tổng chi tiêu hợp lệ (SUM theo user_id). Mã percent/fixed giảm trên tạm tính → trừ discount_amount;
     * mã ship_* giảm trên phí giao → giữ subtotal; không cộng phí giao. coupon_id có FK restrict và type bị khóa
     * khi mã đã dùng, nên JOIN theo type hiện tại vẫn đúng với đơn cũ.
     */
    public function spendQuery(): Builder
    {
        $subtotalTypes = "'".CouponType::Percent->value."','".CouponType::Fixed->value."'";

        return Order::toBase()
            ->leftJoin('coupons', 'coupons.id', '=', 'orders.coupon_id')
            ->where('orders.status', OrderStatus::Completed->value)
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->selectRaw("COALESCE(SUM(GREATEST(0, orders.subtotal - CASE WHEN coupons.type IN ($subtotalTypes) THEN orders.discount_amount - orders.shipping_discount_amount ELSE 0 END)), 0) AS spend");
    }

    public function spend(User $user): int
    {
        return (int) $this->spendQuery()->where('orders.user_id', $user->id)->first()->spend;
    }

    /** @return array<string, int> mã hạng => chi tiêu tối thiểu, theo thứ hạng tăng dần. Thiếu key → RuntimeException. */
    public function thresholds(): array
    {
        $values = $this->settings->values(array_values(VipTier::SETTING_KEYS));
        $out = [VipTier::Dong->value => 0];
        foreach (VipTier::SETTING_KEYS as $tier => $key) {
            $out[$tier] = (int) $values[$key];
        }

        return $out;
    }

    /** @param  array<string, int|null>  $thresholds */
    public static function tierForSpend(int $spend, array $thresholds): VipTier
    {
        foreach (array_reverse(VipTier::cases()) as $tier) {
            $min = $thresholds[$tier->value] ?? null;
            if ($min !== null && $spend >= $min) {
                return $tier;
            }
        }

        return VipTier::Dong;
    }

    public function tierFor(User $user): VipTier
    {
        return self::tierForSpend($this->spend($user), $this->thresholds());
    }

    /** @return array<string, mixed> dữ liệu GET /me/membership */
    public function summary(User $user): array
    {
        $thresholds = $this->thresholds();
        $spend = $this->spend($user);
        $tier = self::tierForSpend($spend, $thresholds);
        $next = VipTier::cases()[$tier->rank() + 1] ?? null;
        $from = $thresholds[$tier->value];
        $to = $next ? $thresholds[$next->value] : null;

        return [
            'tier' => $tier->value,
            'tier_label' => $tier->label(),
            'spend' => $spend,
            'next_tier' => $next?->value,
            'next_tier_label' => $next?->label(),
            'next_min_spend' => $to,
            'remaining' => $to === null ? 0 : max(0, $to - $spend),
            'progress_percent' => $to === null ? 100 : (int) min(100, intdiv(max(0, $spend - $from) * 100, max(1, $to - $from))),
            'tiers' => array_map(fn (VipTier $t) => ['code' => $t->value, 'label' => $t->label(), 'min_spend' => $thresholds[$t->value]], VipTier::cases()),
        ];
    }
}
