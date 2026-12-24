<?php

namespace App\Enums;

enum ActorRole: string
{
    use HasLabel;

    case Customer = 'customer';
    case Staff = 'staff';
    case Admin = 'admin';
    case Shipper = 'shipper';
    case System = 'system';
    case Vnpay = 'vnpay';
    case Sepay = 'sepay';
}
