<?php

namespace App\Services\Order;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\User;
use App\Services\Coupon\CouponService;
use App\Services\Shipping\ShippingFeeService;
use Illuminate\Support\Collection;

// Bảng tiền của đơn (luôn tính ở backend): dùng chung cho preview và POST /orders.
// Giá lấy từ Product::current_price và isAvailable() như CartResource – không viết công thức giá lần 2. Không ghi CSDL.
class PricingService
{
    public function __construct(private readonly ShippingFeeService $shipping, private readonly CouponService $coupons) {}

    /**
     * @param  Collection<int, CartItem>  $cartItems  nạp qua CartService::items() (product withTrashed()->forCard)
     * @param  bool  $lockCoupon  true khi đặt đơn: khóa dòng coupons (khóa, không ghi).
     *                            Kết quả có khóa nội bộ applied_coupons ['subtotal' => ?Coupon, 'shipping' => ?Coupon]; preview bỏ đi.
     * @param  ?string  $shippingCouponCode  null = request cũ một ô (không có key); chuỗi, kể cả "" = request hai ô
     */
    public function quote(Collection $cartItems, Address $address, ?string $couponCode = null, ?User $user = null, bool $lockCoupon = false, ?string $shippingCouponCode = null): array
    {
        $issues = [];
        $items = $cartItems->map(function (CartItem $item) use (&$issues) {
            $product = $item->product;
            $sellable = $product->isAvailable();
            $available = $sellable ? (int) $product->stock : 0;
            $name = $product->localized('name');

            if (! $sellable) {
                $issues[] = ['code' => 'PRODUCT_UNAVAILABLE', 'product_id' => $product->id, 'message' => __('api.order.issue_unavailable', ['name' => $name])];
            } elseif ($item->quantity > $available) {
                $issues[] = ['code' => 'OUT_OF_STOCK', 'product_id' => $product->id, 'message' => __('api.order.issue_out_of_stock', ['name' => $name, 'count' => $available])];
            }

            return [
                'product_id' => $product->id,
                'name' => $name,
                'unit_price' => $product->current_price,
                'quantity' => $item->quantity,
                'line_total' => $sellable ? $product->current_price * $item->quantity : 0, // SP ngừng bán không tính tiền
                'available' => $available, // số tồn còn bán, cùng nghĩa với OUT_OF_STOCK.available
            ];
        })->values();

        $subtotal = (int) $items->sum('line_total');
        $shipping = $this->shipping->quote($address->lat, $address->lng, $subtotal);
        if ($cartItems->isEmpty()) {
            $issues[] = ['code' => 'CART_EMPTY', 'product_id' => null, 'message' => __('api.order.cart_empty')];
        }
        if (! $shipping['in_range']) {
            $issues[] = ['code' => 'OUT_OF_DELIVERY_RANGE', 'product_id' => null, 'message' => __('api.errors.OUT_OF_DELIVERY_RANGE')];
        }
        // $shippingCouponCode === null = client cũ (không gửi key shipping_coupon_code): ô coupon_code nhận cả mã ship.
        // Chuỗi (kể cả "") = client hai ô: coupon_code chỉ nhận mã món, shipping_coupon_code chỉ nhận mã phí giao (sai ô → wrong_type).
        // "" / chỉ khoảng trắng = ô đó không dùng mã. percent/fixed giảm trên tạm tính, ship_* trên phí giao;
        // ngưỡng miễn phí giao vẫn xét theo subtotal trước giảm; mỗi mã tự kiểm đủ điều kiện của nó.
        $code = trim((string) $couponCode);
        $shipCode = trim((string) $shippingCouponCode);
        $dual = $shippingCouponCode !== null;
        if ($lockCoupon && $code !== '' && $shipCode !== '') {
            // Khóa hai dòng coupons theo id tăng dần trước khi kiểm từng mã: hai đơn cùng cặp mã không khóa chéo nhau.
            Coupon::whereIn('code', [CouponService::normalize($code), CouponService::normalize($shipCode)])->orderBy('id')->lockForUpdate()->get();
        }
        $applied = ['subtotal' => null, 'shipping' => null];
        $amounts = ['subtotal' => 0, 'shipping' => 0];
        $slot = function (string $raw, ?string $expects) use ($user, $subtotal, $lockCoupon, $shipping, &$issues, &$applied, &$amounts): ?array {
            if ($raw === '') {
                return null;
            }
            $eval = $this->coupons->evaluate($raw, $user, $subtotal, $lockCoupon, $shipping);
            // Chỉ báo sai ô khi mã "nhìn thấy được" (cùng điều kiện lộ applies_to); mã riêng/không quyền vẫn y như not_found.
            $visible = $eval['coupon']?->is_active ? $eval['coupon'] : null;
            if ($visible && $expects !== null && $visible->type->appliesTo() !== $expects) {
                $eval = ['valid' => false, 'reason' => 'wrong_type', 'message' => __("api.coupon.wrong_type_$expects"), 'discount' => 0] + $eval;
            }
            if ($eval['valid']) {
                $key = $eval['coupon']->type->appliesTo();
                [$applied[$key], $amounts[$key]] = [$eval['coupon'], $eval['discount']];
            } else {
                $issues[] = ['code' => 'COUPON_INVALID', 'product_id' => null, 'message' => $eval['message']];
            }

            return [
                'code' => CouponService::normalize($raw),
                'valid' => $eval['valid'],
                'reason' => $eval['reason'],
                'message' => $eval['message'],
                'applies_to' => $visible?->type->appliesTo(),
            ];
        };
        $coupon = $slot($code, $dual ? 'subtotal' : null);
        if ($shipCode !== '' && CouponService::normalize($shipCode) === CouponService::normalize($code)) {
            // Một mã không áp hai lần; không gọi evaluate lần hai nên không đếm limiter.
            $issues[] = ['code' => 'COUPON_INVALID', 'product_id' => null, 'message' => __('api.coupon.duplicate')];
            $shippingCoupon = ['code' => CouponService::normalize($shipCode), 'valid' => false, 'reason' => 'duplicate', 'message' => __('api.coupon.duplicate'), 'applies_to' => null];
        } else {
            $shippingCoupon = $slot($shipCode, 'shipping');
        }
        $discount = $amounts['subtotal'] + $amounts['shipping'];

        return [
            'items' => $items->all(),
            'subtotal' => $subtotal,
            'shipping_fee' => $shipping['shipping_fee'], // null khi ngoài vùng
            'distance_km' => $shipping['distance_km'],
            'max_radius_km' => $shipping['max_radius_km'],
            'in_range' => $shipping['in_range'],
            'discount_amount' => $discount, // tổng hai khoản giảm
            'subtotal_discount_amount' => $amounts['subtotal'],
            'shipping_discount_amount' => $amounts['shipping'],
            'coupon' => $coupon,
            'shipping_coupon' => $shippingCoupon,
            // Mỗi khoản đã chặn ≤ nền của nó (tạm tính / phí giao) nên total ≥ 0.
            'total' => $subtotal + ($shipping['shipping_fee'] ?? 0) - $discount,
            'can_place_order' => $issues === [],
            'issues' => $issues,
            'applied_coupons' => $applied,
        ];
    }
}
