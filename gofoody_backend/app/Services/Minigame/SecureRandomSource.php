<?php

namespace App\Services\Minigame;

// random_int dùng CSPRNG của hệ điều hành.
class SecureRandomSource implements RandomSource
{
    public function int(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
