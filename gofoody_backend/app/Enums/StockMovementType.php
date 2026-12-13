<?php

namespace App\Enums;

enum StockMovementType: string
{
    use HasLabel;

    case Import = 'import';
    case Reserve = 'reserve';
    case Release = 'release';
    case Sell = 'sell';
    case Return = 'return';
    case Adjust = 'adjust';
    case Expire = 'expire';
}
