<?php

namespace App\Services\Notification;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\SendOrderPushNotification;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\ApiConnectionFailed;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\QuotaExceeded;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Kreait\Firebase\Exception\Messaging\ServerError;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Kreait\Firebase\Messaging\CloudMessage;
use RuntimeException;
use Throwable;

// Push FCM cho thông báo đơn hàng. Bổ sung cho thông báo trong app, không thay thế:
// gửi thất bại không ảnh hưởng đơn/VNPay/bản ghi notifications. Không cam kết exactly-once.
class PushService
{
    // Gọi bên trong transaction của nơi tạo thông báo: chỉ đưa vào hàng đợi sau commit (rollback → không push).
    // Lỗi đưa vào hàng đợi chỉ ghi log để giao dịch đã commit không biến thành lỗi khiến người dùng thử lại.
    public function queue(Notification $notification): void
    {
        $id = $notification->id;
        DB::afterCommit(function () use ($id) {
            try {
                SendOrderPushNotification::dispatch($id);
            } catch (Throwable $e) {
                Log::channel('integrations')->error('fcm push không đưa được vào hàng đợi', ['notification_id' => $id, 'error' => $e::class]);
            }
        });
    }

    // Lỗi tạm thời → ném lại để job thử lại; token chết → xóa có điều kiện, không thử lại; lỗi khác → chỉ ghi log.
    public function send(int $notificationId): void
    {
        $notification = Notification::with('user')->find($notificationId);
        $user = $notification?->user;
        $token = $user?->fcm_token;
        if ($token === null || $user->role !== UserRole::Customer || $user->status !== UserStatus::Active) {
            return;
        }

        // Màn hình khóa chỉ thấy nội dung chung; data chỉ có định danh để mở chi tiết đơn.
        // Ngôn ngữ của người nhận, không theo locale mặc định của queue worker.
        $locale = $user->notificationLocale();
        $message = CloudMessage::new()
            ->toToken($token)
            ->withNotification(['title' => __('api.push.order.title', [], $locale), 'body' => __('api.push.order.body', [], $locale)])
            ->withData([
                'type' => 'order_status',
                'order_id' => (string) ($notification->data['order_id'] ?? ''),
                'notification_id' => (string) $notification->id,
                // Người nhận do server xác định (notifications.user_id), để app chỉ xử lý push của đúng tài khoản đang mở.
                'recipient_id' => (string) $user->id,
            ]);

        try {
            app(Messaging::class)->send($message);
        } catch (NotFound|InvalidMessage|SenderIdMismatch $e) {
            // Kreait gắn mọi HTTP 400 là InvalidMessage (cả payload sai): chỉ gỡ khi Google báo token sai (regex như SendReport::messageTargetWasInvalid).
            if ($e instanceof InvalidMessage && preg_match('/((not.+valid)|invalid).+token/i', $e->getMessage()) !== 1) {
                Log::channel('integrations')->error('fcm push payload không hợp lệ, giữ token', ['notification_id' => $notificationId, 'error' => $e::class]);

                return;
            }
            // So khớp token: thiết bị có thể đã đăng ký token mới trong lúc gửi.
            User::whereKey($user->id)->where('fcm_token', $token)->update(['fcm_token' => null]);
            Log::channel('integrations')->warning('fcm token không còn hợp lệ, đã gỡ', ['user_id' => $user->id, 'error' => $e::class]);
        } catch (ApiConnectionFailed|ServerUnavailable|ServerError|QuotaExceeded $e) {
            Log::channel('integrations')->warning('fcm push lỗi tạm thời', ['notification_id' => $notificationId, 'error' => $e::class]);
            // Không ném lại exception gốc: thông điệp của nó có thể chứa dữ liệu từ Google, failed_jobs chỉ cần tên lớp.
            throw new RuntimeException('FCM transient: '.$e::class);
        } catch (Throwable $e) {
            Log::channel('integrations')->error('fcm push lỗi', ['notification_id' => $notificationId, 'error' => $e::class]);
        }
    }
}
