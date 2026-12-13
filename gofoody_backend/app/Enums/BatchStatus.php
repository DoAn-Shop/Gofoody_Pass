<?php

namespace App\Enums;

enum BatchStatus: string
{
    use HasLabel;

    case Active = 'active';
    case Locked = 'locked';
    case Expired = 'expired';
    case SoldOut = 'sold_out';
    // "Xóa" lô hết hạn = lưu trữ, không xóa dòng (stock_movements chỉ ghi thêm, có khóa ngoại tới lô).
    case Archived = 'archived';
}
