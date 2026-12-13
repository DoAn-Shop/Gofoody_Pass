<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SupportRequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// status, payment_status và các khoản tiền do Service gán tường minh, không fillable
#[Fillable(['code', 'payment_method', 'coupon_id', 'coupon_code', 'shipping_coupon_id', 'shipping_coupon_code', 'distance_km', 'receiver_name', 'receiver_phone', 'shipping_address', 'shipping_lat', 'shipping_lng', 'address_note', 'note', 'idempotency_key', 'reserved_until', 'confirmed_at', 'delivered_at', 'completed_at', 'cancelled_at', 'cancel_reason', 'cancelled_by'])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'discount_amount' => 'integer',
            'shipping_discount_amount' => 'integer',
            'total' => 'integer',
            'distance_km' => 'float',
            'shipping_lat' => 'float',
            'shipping_lng' => 'float',
            'reserved_until' => 'datetime',
            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    // Dòng đơn chỉ được đánh giá khi đơn đã giao hoặc hoàn thành.
    public const REVIEWABLE = [OrderStatus::Delivered, OrderStatus::Completed];

    // QR đơn: 128 bit ngẫu nhiên, 32 hex; chỉ dùng để mở chi tiết đơn sau khi backend kiểm quyền.
    public static function newQrToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, self::REVIEWABLE, true);
    }

    // Khách tự hủy: COD chờ xác nhận hoặc VNPay chờ thanh toán, bất cứ lúc nào.
    public function customerCancellable(): bool
    {
        return ($this->status === OrderStatus::PendingConfirmation && $this->payment_method === PaymentMethod::Cod)
            || ($this->status === OrderStatus::PendingPayment && $this->payment_method === PaymentMethod::Vnpay);
    }

    // Còn được tạo URL VNPay: chờ thanh toán và còn ≥ 2 phút giữ hàng để khách kịp trả.
    public function vnpayPayable(): bool
    {
        return $this->payment_method === PaymentMethod::Vnpay
            && $this->status === OrderStatus::PendingPayment
            && $this->reserved_until?->isAfter(now()->addMinutes(2)) === true;
    }

    // Tiền VNPay về muộn sau khi đơn đã hủy/hết hạn → cần hoàn tiền thủ công.
    public function refundPending(): bool
    {
        return $this->payments()->where('status', PaymentAttemptStatus::Paid)->whereNotNull('refund_note')->exists();
    }

    // Yêu cầu hỗ trợ: mọi trạng thái trừ khi chưa có đơn thật sự (chưa trả/trả lỗi), và còn ít nhất một loại yêu cầu chưa mở.
    public function canRequestSupport(): bool
    {
        if (in_array($this->status, [OrderStatus::PendingPayment, OrderStatus::PaymentFailed], true)) {
            return false;
        }

        return $this->supportRequests()->whereIn('status', SupportRequest::ACTIVE)->distinct()->count('type') < count(SupportRequestType::cases());
    }

    // Tiền shipper thu khi giao: COD chưa trả → total, còn lại 0.
    public function codAmount(): int
    {
        return $this->payment_method === PaymentMethod::Cod && $this->payment_status !== PaymentStatus::Paid ? $this->total : 0;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'shipping_coupon_id');
    }

    // Đơn cũ để mã ship ở coupon_id. Nhận diện qua loại mã (bị khóa khi đã có đơn, khóa ngoại không cho xóa),
    // không qua shipping_discount_amount = 0. Đơn mới không bao giờ để mã ship ở coupon_id.
    public function hasLegacyShippingCoupon(): bool
    {
        return $this->coupon_id !== null && (bool) $this->coupon?->type->isShipping();
    }

    public function shippingDiscount(): int
    {
        return $this->hasLegacyShippingCoupon() ? (int) $this->discount_amount : (int) $this->shipping_discount_amount;
    }

    public function subtotalDiscount(): int
    {
        return (int) $this->discount_amount - $this->shippingDiscount();
    }

    public function productCouponCode(): ?string
    {
        return $this->hasLegacyShippingCoupon() ? null : $this->coupon_code;
    }

    public function shippingCouponCode(): ?string
    {
        return $this->hasLegacyShippingCoupon() ? $this->coupon_code : $this->shipping_coupon_code;
    }

    // `subtotal` | `shipping` | `both` (đơn hai mã) | null khi đơn không giảm.
    public function discountAppliesTo(): ?string
    {
        $sub = $this->subtotalDiscount() > 0;
        $ship = $this->shippingDiscount() > 0;

        return match (true) {
            $sub && $ship => 'both',
            $ship => 'shipping',
            $sub => 'subtotal',
            default => null,
        };
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class);
    }

    public function deliveryAssignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class);
    }

    // Shipper khách được thấy: assignment đang mở (assigned_to_shipper → delivering) hoặc đã giao xong. Mỗi đơn có tối đa 1.
    public function shipperAssignment(): HasOne
    {
        return $this->hasOne(DeliveryAssignment::class)->whereIn('status', [AssignmentStatus::Active, AssignmentStatus::Completed]);
    }

    public function deliveryOtps(): HasMany
    {
        return $this->hasMany(DeliveryOtp::class);
    }

    // Tối đa 2 lượt (mã món + mã phí giao), UNIQUE(order_id, coupon_id).
    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }
}
