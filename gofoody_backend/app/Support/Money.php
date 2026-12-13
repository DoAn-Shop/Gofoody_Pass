<?php

namespace App\Support;

// Hiển thị tiền trên web Admin/Staff: "150.000 ₫". Chỉ định dạng, không tính/làm tròn tiền
// (cột decimal lưu VND nguyên). API/Flutter và thông báo mã giảm giá giữ định dạng riêng.
final class Money
{
    public static function vnd(int|float|string|null $amount): string
    {
        return number_format((int) $amount, 0, ',', '.').' ₫';
    }
}
