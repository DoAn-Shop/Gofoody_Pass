<?php

namespace App\Enums;

// Hạng thành viên theo chi tiêu hợp lệ trọn đời. Thứ tự case = thứ hạng; so sánh bằng rank(), không so chuỗi.
enum VipTier: string
{
    use HasLabel;

    case Dong = 'dong';
    case Bac = 'bac';
    case Vang = 'vang';
    case KimCuong = 'kim_cuong';

    // Ngưỡng chi tiêu tối thiểu nằm trong Settings; Đồng luôn là 0, không có key.
    public const SETTING_KEYS = [
        'bac' => 'vip_silver_min_spend',
        'vang' => 'vip_gold_min_spend',
        'kim_cuong' => 'vip_diamond_min_spend',
    ];

    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    /** Hạng Admin được chọn làm hạng tối thiểu của mã (Đồng = mọi hạng → để NULL). @return list<self> */
    public static function couponTiers(): array
    {
        return [self::Bac, self::Vang, self::KimCuong];
    }
}
