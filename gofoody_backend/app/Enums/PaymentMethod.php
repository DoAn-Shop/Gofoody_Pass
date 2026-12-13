<?php

namespace App\Enums;

enum PaymentMethod: string
{
    use HasLabel;

    case Cod = 'cod';
    case Vnpay = 'vnpay';
}
