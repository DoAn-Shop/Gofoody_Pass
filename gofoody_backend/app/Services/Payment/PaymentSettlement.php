<?php

namespace App\Services\Payment;

use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Coupon\CouponService;
use App\Services\Inventory\InventoryService;
use App\Services\Notification\NotificationService;
use App\Services\Support\SupportRequestService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class PaymentSettlement
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SupportRequestService $support,
        private readonly CouponService $coupons,
        private readonly NotificationService $notifications,
    ) {}

    // Cổng đã xác thực và khóa orders → payments trong cùng transaction.
    // false: đơn không còn chờ thanh toán, tuyệt đối không bán hàng lần thứ hai.
    public function apply(Order $order, Payment $payment): bool
    {
        if ($payment->order_id !== $order->id || $payment->method !== $order->payment_method
            || ! $payment->method->isOnline() || $payment->amount !== $order->total
            || ! in_array($payment->status, [PaymentAttemptStatus::Paid, PaymentAttemptStatus::Failed], true)) {
            throw new \LogicException('Inconsistent payment');
        }
        $paid = $payment->status === PaymentAttemptStatus::Paid;
        if ($order->status !== OrderStatus::PendingPayment) {
            if ($paid) {
                $this->flagLatePayment($order, $payment);
            }

            return false;
        }

        // Hàng vẫn đang giữ (kể cả khi đã quá reserved_until mà scheduler chưa nhả) → chốt bán được.
        if (! $paid) {
            $this->coupons->releaseUsage($order); // orders → payments → coupons → batches
        }
        $paid ? $this->inventory->commit($order) : $this->inventory->release($order);
        $to = $paid ? OrderStatus::PendingConfirmation : OrderStatus::PaymentFailed;
        $order->forceFill(['status' => $to, 'payment_status' => $paid ? PaymentStatus::Paid : PaymentStatus::Failed])->save();
        $order->statusHistories()->create([
            'from_status' => OrderStatus::PendingPayment,
            'to_status' => $to,
            'changed_by' => null,
            'changed_by_role' => ActorRole::from($payment->method->value),
            'note' => $paid ? null : $payment->method->label().' mã '.$payment->response_code,
        ]);
        $this->notifications->orderStatusChanged($order, OrderStatus::PendingPayment); // chỉ payment_failed sinh thông báo
        // Các lần thử khác của đơn hết hiệu lực; nếu khách vẫn trả bằng URL cũ → nhánh tiền về muộn ở trên.
        $order->payments()->whereKeyNot($payment->id)->where('status', PaymentAttemptStatus::Pending)->update(['status' => PaymentAttemptStatus::Failed]);

        return true;
    }

    private function flagLatePayment(Order $order, Payment $payment): void
    {
        // Đơn đã có tiền trước đó thì khoản này là chuyển trùng, không phải tiền về muộn. Ghi chú nội bộ luôn là tiếng Việt.
        $reason = in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::Refunded], true) ? 'khách chuyển trùng' : 'tiền về muộn';
        $state = __('enums.order_status.'.$order->status->value, [], 'vi');
        $payment->forceFill(['refund_note' => Str::ucfirst($reason)." khi đơn ở trạng thái {$state} – cần hoàn tiền thủ công"])->save();
        // Đơn hoàn thành đã hoàn tiền mà khách chuyển trùng: đưa về paid sẽ tính lại doanh thu và hạng VIP của đơn đã hoàn.
        // Khoản mới vẫn được theo dõi qua refund_note và yêu cầu hoàn tiền.
        if ($order->status !== OrderStatus::Completed || $order->payment_status !== PaymentStatus::Refunded) {
            $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();
        }
        $this->support->openRefundRequest($order, "Hoàn tiền {$payment->method->label()} cho đơn {$order->code}: {$reason} ở giao dịch {$payment->transaction_ref}.");
        $this->notifications->refundPending($order); // cùng transaction IPN; IPN gửi lại bị chặn bởi raw_response
        Log::channel('integrations')->critical($payment->method->value.' tiền về muộn, cần hoàn tiền', [
            'order_code' => $order->code, 'txn_ref' => $payment->transaction_ref, 'amount' => $payment->amount, 'order_status' => $order->status->value,
        ]);
    }
}
