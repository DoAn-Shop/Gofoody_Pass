<?php

namespace App\Services\Order;

use App\Enums\ActorRole;
use App\Enums\AllocationState;
use App\Enums\AssignmentStatus;
use App\Enums\BatchStatus;
use App\Enums\DeliveryFailureReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\OrderItemBatch;
use App\Models\User;
use App\Services\Coupon\CouponService;
use App\Services\Inventory\InventoryService;
use App\Services\Notification\NotificationService;
use App\Services\Support\SupportRequestService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Chuyển trạng thái đơn phía staff/admin (kể cả hủy). Cạnh của khách, IPN, scheduler giữ ở
// OrderService/VnpayService; phân công và các bước shipper ở DeliveryService.
class OrderStatusService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SupportRequestService $support,
        private readonly CouponService $coupons,
        private readonly NotificationService $notifications,
    ) {}

    // Dùng cho kiểm tra trong transition() và cho nút trên trang chi tiết đơn.
    /** @return list<OrderStatus> */
    public function allowedTransitions(Order $order): array
    {
        return match ($order->status) {
            OrderStatus::PendingConfirmation => [OrderStatus::Confirmed, OrderStatus::Cancelled],
            OrderStatus::Confirmed => [OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Preparing => [OrderStatus::ReadyForDelivery, OrderStatus::Cancelled],
            // Sang assigned_to_shipper (và đổi shipper) chỉ qua DeliveryService::assign.
            OrderStatus::ReadyForDelivery, OrderStatus::RedeliveryRequested, OrderStatus::AssignedToShipper => [OrderStatus::Cancelled],
            OrderStatus::DeliveryFailed => [OrderStatus::RedeliveryRequested, OrderStatus::Cancelled],
            default => [],
        };
    }

    // Thứ tự khóa orders → payments → batches, giống khách hủy, IPN và scheduler.
    public function transition(int $orderId, OrderStatus $to, User $by, ?string $note = null, ?string $reason = null): Order
    {
        // Route đã có role:staff,admin; kiểm lại cho lệnh order:staff gọi thẳng Service.
        if (! in_array($by->role, [UserRole::Staff, UserRole::Admin], true)) {
            throw new AuthorizationException;
        }
        if ($to === OrderStatus::Cancelled && blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('validation.required', ['attribute' => __('validation.attributes.cancel_reason')])]);
        }

        return DB::transaction(function () use ($orderId, $to, $by, $note, $reason) {
            // Kiểm lại sau khi khóa: staff thứ hai bấm cùng lúc chờ ở đây rồi thấy trạng thái mới → 409.
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $from = $order->status;
            if (! in_array($to, $this->allowedTransitions($order), true)) {
                throw new BusinessException('INVALID_TRANSITION', 409, errors: ['from' => $from->value, 'to' => $to->value]);
            }

            match ($to) {
                OrderStatus::Confirmed => $this->confirm($order, $by),
                OrderStatus::Cancelled => $this->cancel($order, $by, $reason),
                default => null,
            };
            $order->status = $to;
            $order->save();
            $order->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $by->id,
                'changed_by_role' => ActorRole::from($by->role->value),
                // Giữ cả hai khi gửi cùng lúc (cột 500 ký tự; reason/note mỗi cái tối đa 255).
                'note' => mb_substr(implode(' – ', array_filter([$reason, $note], 'filled')), 0, 500) ?: null,
            ]);
            $this->notifications->orderStatusChanged($order, $from); // cùng transaction

            return $order;
        }, 3);
    }

    // COD: reserved → sold đúng lô đã giữ. VNPay đã sold lúc IPN nên commit() không làm gì.
    private function confirm(Order $order, User $by): void
    {
        $this->assertNoExpiredBatch($order);
        $this->inventory->commit($order, $by);
        $order->confirmed_at = now();
    }

    // COD còn giữ (reserved) hoặc VNPay đã bán (sold) ở lô hết hạn → chặn, staff chỉ được từ chối.
    // Hết hạn = status expired hoặc exp_date <= hôm nay (ngày PHP): không lọt khi batches:expire chưa chạy.
    private function assertNoExpiredBatch(Order $order): void
    {
        $rows = OrderItemBatch::query()
            ->join('order_items', 'order_items.id', '=', 'order_item_batches.order_item_id')
            ->join('batches', 'batches.id', '=', 'order_item_batches.batch_id')
            ->where('order_items.order_id', $order->id)
            ->whereIn('order_item_batches.state', [AllocationState::Reserved, AllocationState::Sold])
            ->where(fn ($q) => $q->where('batches.status', BatchStatus::Expired)->orWhere('batches.exp_date', '<=', today()->toDateString()))
            ->orderBy('order_item_batches.id')
            ->get(['order_items.product_id', 'order_items.product_name', 'batches.id as batch_id', 'batches.batch_code', 'batches.exp_date', 'order_item_batches.quantity']);

        if ($rows->isNotEmpty()) {
            throw new BusinessException('BATCH_EXPIRED', 409, errors: ['items' => $rows->map(fn ($r) => [
                'product_id' => (int) $r->product_id,
                'name' => $r->product_name,
                'batch_id' => (int) $r->batch_id,
                'batch_code' => $r->batch_code,
                'exp_date' => (string) $r->exp_date,
                'quantity' => (int) $r->quantity,
            ])->values()->all()]);
        }
    }

    // Hoàn kho đúng lô: phần còn giữ → release, phần đã bán → returnSold (mỗi hàm chỉ xử lý phân bổ đúng state của nó).
    private function cancel(Order $order, User $by, string $reason): void
    {
        $paid = $order->payments()->where('status', PaymentAttemptStatus::Paid)->orderBy('id')->lockForUpdate()->get();
        $this->coupons->releaseUsage($order); // orders → payments → coupons → batches
        $this->inventory->release($order, $by);
        $this->inventory->returnSold($order, $by);
        // Hủy khi assigned_to_shipper → assignment đang mở thất bại (đơn đã khóa nên shipper không lấy hàng chen vào).
        $order->deliveryAssignments()->where('status', AssignmentStatus::Active)->update([
            'status' => AssignmentStatus::Failed->value,
            'failure_reason' => DeliveryFailureReason::Other->value,
            'failure_note' => mb_substr("Đơn bị hủy: {$reason}", 0, 500),
            'finished_at' => now(),
        ]);

        if ($paid->isNotEmpty()) {
            // VNPay đã trả: giữ payment_status paid, refund_note bật refund_pending, tạo hàng chờ hoàn tiền.
            // Đơn có thể đã trả nhiều lần (tiền về muộn): lần nào cũng phải hoàn, lần đã có ghi chú thì giữ nguyên ghi chú.
            $paid->whereNull('refund_note')->each(fn ($p) => $p->forceFill(['refund_note' => mb_substr("Nhân viên hủy đơn đã thanh toán – cần hoàn tiền thủ công. Lý do: {$reason}", 0, 500)])->save());
            $this->support->openRefundRequest($order, "Hoàn tiền VNPay cho đơn {$order->code} do cửa hàng hủy. Lý do: {$reason}");
        } else {
            $order->payment_status = PaymentStatus::Failed; // COD: cod_pending → failed
        }
        $order->forceFill(['cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason]);
    }
}
