<?php

namespace App\Enums;

enum SepayResolution: string
{
    use HasLabel;

    case Refunded = 'refunded';
    case NoAction = 'no_action';
    case Confirmed = 'confirmed';

    // Hai kết luận đã gắn với tiền: mở lại vì xung đột rồi đóng thì vẫn phải giữ.
    public function isFinal(): bool
    {
        return $this === self::Refunded || $this === self::Confirmed;
    }
}
