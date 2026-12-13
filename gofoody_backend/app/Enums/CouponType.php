<?php

namespace App\Enums;

enum CouponType: string
{
    use HasLabel;

    case Percent = 'percent';
    case Fixed = 'fixed';
    // Giảm trên phí giao hàng, không trên tạm tính. ship_pct 100 = miễn phí giao.
    case ShipPercent = 'ship_pct';
    case ShipFixed = 'ship_fixed';

    public function isShipping(): bool
    {
        return $this === self::ShipPercent || $this === self::ShipFixed;
    }

    public function isPercent(): bool
    {
        return $this === self::Percent || $this === self::ShipPercent;
    }

    // Giá trị `applies_to` / `discount_applies_to` của API.
    public function appliesTo(): string
    {
        return $this->isShipping() ? 'shipping' : 'subtotal';
    }
}
