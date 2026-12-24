<?php

namespace App\Services\Delivery;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// Trạng thái tiền mặt của đơn theo góc nhìn một shipper. Chỉ đọc để hiển thị; không đổi cod_amount,
// payment, OTP hay trạng thái đơn. Bảng payments không trỏ tới assignment, nên "đã thu" chỉ khi chính shipper có assignment
// completed (verifyOtp tạo assignment completed và payment COD trong cùng transaction, mỗi đơn tối đa một) và có đúng một
// payment COD paid khớp tổng đơn. Thiếu hoặc lệch dữ liệu → unknown, không bao giờ tự suy ra collected/prepaid.
final class CashCollection
{
    public const TO_COLLECT = 'to_collect';

    public const COLLECTED = 'collected';

    public const NOT_COLLECTED = 'not_collected';

    public const PREPAID = 'prepaid';

    public const UNKNOWN = 'unknown';

    // Trạng thái đơn mà shipper đang giữ hàng và sẽ thu tiền khi giao.
    private const COLLECTING = [OrderStatus::AssignedToShipper, OrderStatus::ShipperReceived, OrderStatus::Delivering];

    private const DELIVERED = [OrderStatus::Delivered, OrderStatus::Completed];

    // Ba cờ EXISTS theo assignment của shipper (nằm trong truy vấn chính) + một truy vấn payment paid cho cả trang: không N+1.
    // Quan hệ payments được nạp CHỈ gồm các lần paid; chỉ dùng cho Shipper resource.
    public static function eagerLoad(Builder $query, User $shipper): Builder
    {
        $mine = fn (AssignmentStatus $status) => fn ($q) => $q->where('shipper_id', $shipper->id)->where('status', $status);

        return $query
            ->withExists([
                'deliveryAssignments as cash_mine_active' => $mine(AssignmentStatus::Active),
                'deliveryAssignments as cash_mine_completed' => $mine(AssignmentStatus::Completed),
                'deliveryAssignments as cash_mine_failed' => $mine(AssignmentStatus::Failed),
            ])
            // Số assignment completed của cả đơn (mọi shipper): khác 1 là dữ liệu lệch → không nhận ai là người thu.
            ->withCount(['deliveryAssignments as cash_completed_count' => fn ($q) => $q->where('status', AssignmentStatus::Completed)])
            ->with(['payments' => fn ($q) => $q->where('status', PaymentAttemptStatus::Paid)
                ->select(['id', 'order_id', 'method', 'amount', 'paid_at', 'refund_note'])]);
    }

    /** @return array{state: string, amount: int, collected_at: ?string} */
    public static function for(Order $order): array
    {
        $flags = [$order->getAttribute('cash_mine_active'), $order->getAttribute('cash_mine_completed'), $order->getAttribute('cash_mine_failed')];
        $completedCount = $order->getAttribute('cash_completed_count');
        if (in_array(null, $flags, true) || $completedCount === null || ! $order->relationLoaded('payments')) {
            return self::result(self::UNKNOWN); // không qua eagerLoad(): không đoán
        }
        [$active, $completed, $failed] = array_map('boolval', $flags);
        $paid = $order->payments;

        return match ($order->payment_method) {
            PaymentMethod::Cod => self::cod($order, $paid, $active, $completed, $failed, (int) $completedCount),
            PaymentMethod::Vnpay, PaymentMethod::Sepay => self::online($order, $paid),
            default => self::result(self::UNKNOWN),
        };
    }

    /** @param Collection<int, Payment> $paid */
    private static function cod(Order $order, Collection $paid, bool $active, bool $completed, bool $failed, int $completedCount): array
    {
        $cod = $paid->filter(fn (Payment $p) => $p->method === PaymentMethod::Cod)->values();

        // Đang được giao lại cho chính mình thì lần mới quyết định, kể cả khi trước đó mình từng thất bại.
        if ($active) {
            return $cod->isEmpty() && $order->payment_status === PaymentStatus::CodPending && in_array($order->status, self::COLLECTING, true)
                ? self::result(self::TO_COLLECT, $order->total)
                : self::result(self::UNKNOWN);
        }
        if ($completed) {
            $payment = $cod->count() === 1 ? $cod->first() : null;

            return $completedCount === 1 && $payment && $payment->amount === $order->total && $order->payment_status === PaymentStatus::Paid
                && in_array($order->status, self::DELIVERED, true)
                ? self::result(self::COLLECTED, $payment->amount, $payment->paid_at?->toIso8601String())
                : self::result(self::UNKNOWN);
        }
        // Mọi assignment của mình đều thất bại (giao thất bại, đơn bị hủy, người khác giao lại): mình không thu.
        if ($failed) {
            return self::result(self::NOT_COLLECTED);
        }

        return self::result(self::UNKNOWN);
    }

    /** @param Collection<int, Payment> $paid */
    private static function online(Order $order, Collection $paid): array
    {
        // Khoản chờ hoàn không tính; đơn vẫn là trả trước nếu còn một lần trả hợp lệ đủ tiền.
        $covered = $paid->contains(fn (Payment $p) => $p->method === $order->payment_method
            && $p->refund_note === null && $p->amount === $order->total);

        return $order->payment_status === PaymentStatus::Paid && $covered
            ? self::result(self::PREPAID)
            : self::result(self::UNKNOWN);
    }

    private static function result(string $state, int $amount = 0, ?string $collectedAt = null): array
    {
        return ['state' => $state, 'amount' => $amount, 'collected_at' => $collectedAt];
    }
}
