<?php

namespace App\Enums;

enum UserRole: string
{
    use HasLabel;

    case Customer = 'customer';
    case Shipper = 'shipper';
    case Staff = 'staff';
    case Admin = 'admin';
}
