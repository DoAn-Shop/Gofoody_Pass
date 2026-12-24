<?php

namespace App\Enums;

enum PaymentMethod: string
{
    use HasLabel;

    case Cod = 'cod';
    case Vnpay = 'vnpay';
    case Sepay = 'sepay';
    public function isOnline(): bool
    {
        return $this !== self::Cod;
    }
}
