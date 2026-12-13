<?php

namespace App\Enums;

enum PaymentStatus: string
{
    use HasLabel;

    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case CodPending = 'cod_pending';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
}
