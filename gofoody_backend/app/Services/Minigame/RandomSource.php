<?php

namespace App\Services\Minigame;

// Nguồn ngẫu nhiên của Minigame, bind trong container để test thay bằng nguồn cố định.
interface RandomSource
{
    /** Số nguyên ngẫu nhiên trong [$min, $max], hai đầu tính cả. */
    public function int(int $min, int $max): int;
}
