<?php

namespace App\Services\Notification;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PostStatus;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Post;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class NotificationService
{
    // Chỉ các mốc khách cần biết. refund_pending không phải trạng thái đơn mà là đơn hủy/tiền về muộn còn nghĩa vụ hoàn.
    private const EVENTS = ['confirmed', 'delivering', 'delivered', 'cancelled', 'delivery_failed', 'payment_failed', 'refund_pending'];

    // Mỗi bản ghi thông báo kèm một push FCM, đưa vào hàng đợi sau commit.
    public function __construct(private readonly PushService $push) {}

    // Gọi ngay sau khi ghi order_status_histories. Không gọi từ luồng do chính khách thao tác (đặt đơn, tự hủy, xác nhận nhận hàng).
    public function orderStatusChanged(Order $order, OrderStatus $from): void
    {
        if ($order->status === $from) {
            return;
        }
        $event = $order->status === OrderStatus::Cancelled && $order->refundPending() ? 'refund_pending' : $order->status->value;
        if (in_array($event, self::EVENTS, true)) {
            $this->notifyOrder($order, $event);
        }
    }

    // VNPay báo tiền về khi đơn không còn chờ thanh toán: khách cần biết khoản này sẽ được hoàn.
    public function refundPending(Order $order): void
    {
        $this->notifyOrder($order, 'refund_pending');
    }

    public function amountMismatch(Order $order, int $received): void
    {
        $this->notifyOrder($order, 'amount_mismatch',
            $order->status === OrderStatus::PendingPayment ? 'amount_mismatch' : 'amount_mismatch_closed',
            ['received' => Money::vnd($received), 'total' => Money::vnd($order->total)]);
    }

    // Kết quả duyệt/từ chối bài cộng đồng. Chỉ thông báo trong app, KHÔNG gửi push FCM.
    public function postModerated(Post $post): void
    {
        $event = $post->status === PostStatus::Published ? 'post_approved' : 'post_rejected';
        $locale = $this->localeOf($post->user_id);
        $notification = new Notification([
            'type' => NotificationType::Community,
            'title' => __("api.notifications.{$event}.title", [], $locale),
            'body' => __("api.notifications.{$event}.body", ['title' => Str::limit($post->title, 60), 'reason' => Str::limit((string) $post->reject_reason, 300)], $locale),
            'data' => ['post_id' => $post->id, 'status' => $post->status->value],
        ]);
        $notification->user_id = $post->user_id;
        $notification->save();
    }

    public function listFor(User $user): LengthAwarePaginator
    {
        return $user->appNotifications()->latest('id')->paginate(20);
    }

    public function unreadCount(User $user): int
    {
        return $user->appNotifications()->whereNull('read_at')->count();
    }

    // Thông báo của người khác → 404 (không tiết lộ tồn tại). Đã đọc thì giữ nguyên read_at (idempotent).
    public function markRead(User $user, int $id): Notification
    {
        $notification = $user->appNotifications()->findOrFail($id);
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    public function markAllRead(User $user): void
    {
        $user->appNotifications()->whereNull('read_at')->update(['read_at' => now()]);
    }

    // Dựng theo users.locale của người nhận, không theo request của Staff/Admin hay job đang chạy.
    // Truyền thẳng locale cho translator nên không đổi app()->getLocale() → không rò sang người nhận sau trong cùng worker.
    private function localeOf(int $userId): string
    {
        return User::find($userId)?->notificationLocale() ?? 'vi';
    }

    private function notifyOrder(Order $order, string $event, ?string $bodyKey = null, array $replace = []): void
    {
        $locale = $this->localeOf($order->user_id);
        $bodyKey ??= ($order->payment_method->value === 'sepay' && in_array($event, ['refund_pending', 'payment_failed'], true) ? 'sepay_' : '').$event;
        $notification = new Notification([
            'type' => NotificationType::OrderStatus,
            'title' => __("api.notifications.{$event}.title", [], $locale),
            'body' => __("api.notifications.{$bodyKey}.body", ['code' => $order->code] + $replace, $locale),
            // Chỉ định danh để mở chi tiết đơn; không lưu OTP, thanh toán hay lý do nội bộ.
            'data' => ['order_id' => $order->id, 'order_code' => $order->code, 'status' => $event],
        ]);
        $notification->user_id = $order->user_id;
        $notification->save();
        $this->push->queue($notification);
    }
}
