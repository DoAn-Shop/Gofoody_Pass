<?php

namespace App\Enums;

enum CouponScope: string
{
    use HasLabel;

    case All = 'all';
    case Category = 'category';
}
