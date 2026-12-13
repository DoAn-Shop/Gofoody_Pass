<?php

namespace App\Jobs;

use App\Services\Notification\PushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Push FCM cho 1 bản ghi notifications. Chỉ mang id: nội dung và token đọc lại lúc chạy.
// Môi trường thật cần `php artisan queue:work` (QUEUE_CONNECTION=database); test dùng sync.
class SendOrderPushNotification implements ShouldQueue
{
    use Queueable;

    // Tối đa 3 lần, chỉ lỗi tạm thời mới ném exception để được thử lại.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $notificationId) {}

    public function handle(PushService $push): void
    {
        $push->send($this->notificationId);
    }
}
