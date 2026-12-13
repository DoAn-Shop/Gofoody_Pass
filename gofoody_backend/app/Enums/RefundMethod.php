<?php

namespace App\Enums;

enum RefundMethod: string
{
    use HasLabel;

    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case VnpayManual = 'vnpay_manual';
}
