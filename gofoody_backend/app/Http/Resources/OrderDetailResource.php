<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Services\Account\AdminUserService;
use App\Support\OrderQr;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Đơn đã lọc theo chủ ở OrderService nên review của dòng đơn là của chính khách đang xem.
        $this->resource->loadMissing('items.review');
        $reviewable = $this->resource->isReviewable();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'qr_token' => $this->qr_token, // null với đơn cũ chưa backfill → app hiện "QR chưa sẵn sàng"
            'qr_url' => filled($this->qr_token) ? OrderQr::uri($this->qr_token) : null, // app vẽ đúng chuỗi này, không tự ghép
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            // true: tiền VNPay về sau khi đơn đã hủy/hết hạn, cửa hàng sẽ hoàn tiền thủ công.
            'refund_pending' => $this->resource->refundPending(),
            // Snapshot lúc đặt. can_review: còn được TẠO đánh giá mới; review_id/my_*: đánh giá đã có.
            'items' => $this->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'product_id' => $i->product_id,
                'name' => $i->product_name,
                'image' => $i->product_image,
                'unit' => $i->unit_name,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'line_total' => $i->line_total,
                'can_review' => $reviewable && $i->review === null,
                'review_id' => $i->review?->id,
                'my_rating' => $i->review?->rating,
                'my_comment' => $i->review?->comment,
                'my_review_hidden' => (bool) $i->review?->is_hidden, // Admin đã ẩn → app không hiện nút Sửa
            ])->all(),
            'subtotal' => $this->subtotal,
            'shipping_fee' => $this->shipping_fee,
            'discount_amount' => $this->discount_amount,
            'discount_applies_to' => $this->discountAppliesTo(), // subtotal | shipping | both | null
            'subtotal_discount_amount' => $this->subtotalDiscount(),
            'shipping_discount_amount' => $this->shippingDiscount(),
            // coupon_code giữ nghĩa cũ "mã đơn đã dùng" (đơn hai mã → mã món); hai field sau tách theo ô.
            'coupon_code' => $this->productCouponCode() ?? $this->shippingCouponCode(),
            'product_coupon_code' => $this->productCouponCode(),
            'shipping_coupon_code' => $this->shippingCouponCode(),
            'total' => $this->total,
            'note' => $this->note,
            'shipping' => [
                'receiver_name' => $this->receiver_name,
                'receiver_phone' => $this->receiver_phone,
                'address' => $this->shipping_address,
                'address_note' => $this->address_note,
                'lat' => $this->shipping_lat,
                'lng' => $this->shipping_lng,
                'distance_km' => $this->distance_km,
            ],
            // Chỉ khi có assignment đang mở hoặc đã giao xong (nạp sẵn shipperAssignment.shipper).
            'shipper' => $this->shipperAssignment ? [
                // Shipper đã bị xóa (shipper_id NULL) → nhãn ẩn danh, không SĐT.
                'name' => $this->shipperAssignment->shipper?->name ?? AdminUserService::DELETED_LABEL,
                'phone' => $this->shipperAssignment->shipper?->phone,
            ] : null,
            'timeline' => $this->statusHistories->sortBy('id')->values()->map(fn (OrderStatusHistory $h) => [
                'status' => $h->to_status->value,
                'label' => $h->to_status->label(),
                'at' => $h->created_at->toIso8601String(),
                'note' => $h->note,
            ])->all(),
            // Backend tính, app chỉ hiển thị nút theo cờ. Cờ khác false tới khi có module tương ứng.
            'actions' => [
                'can_cancel' => $this->resource->customerCancellable(),
                'can_confirm_received' => $this->status === OrderStatus::Delivered,
                'can_request_support' => $this->resource->canRequestSupport(),
                'can_pay' => ($this->resource->vnpayPayable() && \App\Services\Payment\VnpayService::available())
                    || ($this->payment_method === \App\Enums\PaymentMethod::Sepay
                        && $this->status === \App\Enums\OrderStatus::PendingPayment
                        && $this->reserved_until?->isFuture() && \App\Services\Payment\SepayService::available()),
                // Đang giao: app gọi GET /orders/{id}/delivery-otp để lấy mã.
                'show_otp' => $this->status === OrderStatus::Delivering,
            ],
            'cancel_reason' => $this->cancel_reason,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'reserved_until' => $this->reserved_until?->toIso8601String(), // cùng định dạng OrderResource
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
