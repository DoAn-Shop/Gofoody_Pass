<?php

namespace App\Enums;

enum NotificationType: string
{
    use HasLabel;

    case OrderStatus = 'order_status';
    case Chat = 'chat';
    case Promotion = 'promotion';
    case Assignment = 'assignment';
    case Community = 'community'; // kết quả kiểm duyệt bài, không gửi FCM
}
