<?php

namespace App\Enums;

enum SupportRequestType: string
{
    use HasLabel;

    case Cancel = 'cancel';
    case Refund = 'refund';
    case Complaint = 'complaint';
    case Other = 'other';
}
