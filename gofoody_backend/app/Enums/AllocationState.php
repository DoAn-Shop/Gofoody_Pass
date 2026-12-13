<?php

namespace App\Enums;

enum AllocationState: string
{
    use HasLabel;

    case Reserved = 'reserved';
    case Sold = 'sold';
    case Released = 'released';
    case Returned = 'returned';
}
