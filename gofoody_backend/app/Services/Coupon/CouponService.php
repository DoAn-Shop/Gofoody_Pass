<?php

namespace App\Services\Coupon;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Enums\VipTier;
use App\Exceptions\BusinessException;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\User;
use App\Services\Vip\VipService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;

// Kiểm điều kiện, tính giảm giá, tiêu/hoàn lượt. percent/fixed giảm trên tạm tính;
// ship_pct/ship_fixed giảm trên phí giao, tối đa bằng phí giao. Mỗi đơn tối đa 1 mã món + 1 mã phí giao.
// Chỉ hỗ trợ scope=all; scope=category bị từ chối rõ ràng, không tính như all.
class CouponService
{
    public const FAILED_CHECKS_PER_MINUTE = 10;

    public const PUBLIC_PER_PAGE = 20;

    public function __construct(private readonly VipService $vip) {}

    public static function normalize(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    /**
     * $lock = true khi đặt đơn: khóa dòng coupons (sau carts, trước orders/batches) để used_count đọc mới nhất và
     * hai đơn tranh lượt cuối chạy lần lượt.
     *
     * $shipping = kết quả ShippingFeeService::quote (preview/đặt đơn); null = chưa biết địa chỉ (POST /coupons/validate):
     * mã ship hợp lệ khi đó trả discount 0, app chờ preview tính.
     *
     * @param  array{in_range: bool, shipping_fee: ?int}|null  $shipping
     * @return array{coupon: ?Coupon, valid: bool, reason: ?string, message: string, discount: int}
     */
    public function evaluate(string $code, ?User $user, int $subtotal, bool $lock = false, ?array $shipping = null): array
    {
        // Chống dò mã: validate, preview và đặt đơn có mã dùng chung một bộ đếm/tài khoản. Chỉ lần kiểm KHÔNG hợp lệ
        // mới bị đếm (preview gọi lại nhiều lần với mã đúng không bị chặn); đủ 10 lần sai/phút → mọi kiểm mã 429.
        $limitKey = $user ? 'coupon-check:'.$user->id : null;
        if ($limitKey && RateLimiter::tooManyAttempts($limitKey, self::FAILED_CHECKS_PER_MINUTE)) {
            throw new BusinessException('TOO_MANY_REQUESTS', 429);
        }

        $coupon = Coupon::where('code', self::normalize($code))->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $fail = function (string $key, string $reason, array $replace = []) use ($coupon, $limitKey) {
            if ($limitKey) {
                RateLimiter::hit($limitKey, 60);
            }

            return ['coupon' => $coupon, 'valid' => false, 'reason' => $reason, 'message' => __("api.coupon.$key", $replace), 'discount' => 0];
        };
        // Mã đúng nhưng không áp được vì phí giao (đã 0 / ngoài vùng) – không phải dò mã nên không đếm limiter.
        $skip = fn (string $key, string $reason, array $replace = []) => ['coupon' => $coupon, 'valid' => false, 'reason' => $reason, 'message' => __("api.coupon.$key", $replace), 'discount' => 0];

        if (! $coupon || ! $coupon->is_active) {
            return $fail('not_found', 'not_applicable');
        }
        // Mã cá nhân (Minigame) chỉ chủ sở hữu dùng được; người khác nhận y như mã không tồn tại (có đếm) để không lộ chủ.
        if ($coupon->owner_user_id !== null && $coupon->owner_user_id !== $user?->id) {
            return ['coupon' => null] + $fail('not_found', 'not_applicable');
        }
        // Kiểm hạng ngay sau khi biết mã tồn tại, trước mọi lý do khác. Mã công khai đã hiện trong kho mã nên báo rõ
        // hạng cần và không đếm limiter; mã riêng tư trả y như mã không tồn tại (có đếm) để không lộ mã và hạng của nó.
        if ($coupon->min_tier !== null && ! $this->userTier($user)->atLeast($coupon->min_tier)) {
            return $coupon->is_public
                ? $skip('tier_required', 'tier_required', ['tier' => $coupon->min_tier->label()])
                : ['coupon' => null] + $fail('not_found', 'not_applicable'); // coupon null → applies_to null như mã không tồn tại
        }
        if ($coupon->scope !== CouponScope::All) {
            return $fail('category_unsupported', 'not_applicable');
        }
        // Giờ app (PHP), không dùng NOW() của MariaDB.
        if (now()->lt($coupon->starts_at)) {
            return $fail('not_started', 'not_started');
        }
        if (now()->gt($coupon->ends_at)) {
            return $fail('expired', 'expired');
        }
        if ($coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit) {
            return $fail('usage_exceeded', 'usage_exceeded');
        }
        if ($user && $coupon->per_user_limit !== null
            && CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $user->id)->count() >= (int) $coupon->per_user_limit) {
            return $fail('per_user_exceeded', 'usage_exceeded');
        }
        if ($subtotal < $coupon->min_order_amount) {
            return $fail('min_order', 'min_order', ['amount' => self::money($coupon->min_order_amount)]);
        }

        if ($coupon->type->isShipping()) {
            if ($shipping === null) {
                return ['coupon' => $coupon, 'valid' => true, 'reason' => null, 'message' => __('api.coupon.shipping_pending'), 'discount' => 0];
            }
            if (! $shipping['in_range']) {
                return $skip('shipping_out_of_range', 'not_applicable');
            }
            if ((int) $shipping['shipping_fee'] <= 0) {
                return $skip('shipping_free', 'shipping_free');
            }
        }

        $discount = $this->discount($coupon, $subtotal, (int) ($shipping['shipping_fee'] ?? 0));
        $key = $coupon->type->isShipping() ? 'applied_shipping' : 'applied';

        return ['coupon' => $coupon, 'valid' => true, 'reason' => null, 'message' => __("api.coupon.$key", ['amount' => self::money($discount)]), 'discount' => $discount];
    }

    // Percent làm tròn xuống tới đồng; trần max_discount_amount (Admin chỉ cho percent/ship_pct);
    // không vượt nền giảm: tạm tính (percent/fixed) hoặc phí giao thực tế (ship_*).
    public function discount(Coupon $coupon, int $subtotal, int $shippingFee = 0): int
    {
        $base = $coupon->type->isShipping() ? $shippingFee : $subtotal;
        $d = match ($coupon->type) {
            CouponType::Percent, CouponType::ShipPercent => intdiv($base * $coupon->value, 100),
            CouponType::Fixed, CouponType::ShipFixed => $coupon->value,
        };
        if ($coupon->max_discount_amount !== null) {
            $d = min($d, $coupon->max_discount_amount);
        }

        return max(0, min($d, $base));
    }

    // Gọi trong transaction đặt đơn, coupon đã bị khóa bởi evaluate(lock: true). UNIQUE(order_id, coupon_id) chặn tiêu một mã hai lần cho một đơn.
    public function consume(Order $order, Coupon $coupon, int $discount): void
    {
        CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $order->user_id, 'order_id' => $order->id, 'discount_amount' => $discount]);
        Coupon::whereKey($coupon->id)->increment('used_count');
    }

    /**
     * Hoàn lượt khi đơn sang cancelled/payment_failed. Gọi trong transaction đã khóa orders (+ payments),
     * TRƯỚC khi đụng batches: thứ tự orders → payments → coupons → batches. Gọi lại lần hai không hoàn thêm.
     * Giữ coupon_id/coupon_code/discount_amount trên orders làm lịch sử.
     */
    public function releaseUsage(Order $order): void
    {
        // Đơn có thể có 2 lượt (món + phí giao); đọc theo coupon_usages, không theo coupon_id (đơn cũ để mã ship ở coupon_id).
        $usages = CouponUsage::where('order_id', $order->id)->orderBy('coupon_id')->get(['id', 'coupon_id']);
        if ($usages->isEmpty()) {
            return;
        }
        Coupon::whereIn('id', $usages->pluck('coupon_id'))->orderBy('id')->lockForUpdate()->get(); // khóa theo id tăng dần
        foreach ($usages as $usage) {
            if (CouponUsage::whereKey($usage->id)->delete() === 1) {
                Coupon::whereKey($usage->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            }
        }
    }

    /**
     * Kho mã công khai cho khách (GET /coupons). Chỉ đọc: không đụng RateLimiter, không ghi gì.
     * Lọc theo cùng điều kiện evaluate() (giờ app), trừ min_order và lượt cá nhân (báo user_limit_reached).
     * my_usage_count là subquery theo đúng khách này, không N+1.
     * Mã trên hạng của khách vẫn hiện, gắn tier_locked = true; hạng chỉ tính khi trang có mã giới hạn hạng.
     */
    public function listPublic(User $user, int $page): LengthAwarePaginator
    {
        $now = now();

        $result = Coupon::query()
            ->where('is_public', true)
            ->where('is_active', true)
            ->where('scope', CouponScope::All->value)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->withCount(['usages as my_usage_count' => fn ($q) => $q->where('user_id', $user->id)])
            ->orderBy('ends_at')
            ->orderBy('id')
            ->paginate(self::PUBLIC_PER_PAGE, page: $page);

        $tier = null;
        foreach ($result->items() as $coupon) {
            $locked = $coupon->min_tier !== null && ! ($tier ??= $this->userTier($user))->atLeast($coupon->min_tier);
            $coupon->setAttribute('tier_locked', $locked);
        }

        return $result;
    }

    // Khách chưa đăng nhập (không xảy ra ở route hiện tại) coi như Đồng.
    private function userTier(?User $user): VipTier
    {
        return $user ? $this->vip->tierFor($user) : VipTier::Dong;
    }

    private static function money(int $v): string
    {
        return number_format($v, 0, ',', '.').'đ';
    }
}
