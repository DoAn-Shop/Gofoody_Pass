<?php

namespace App\Console\Commands;

use App\Services\Minigame\IngredientQuizService;
use Illuminate\Console\Command;

// Chốt lượt quiz quá 15 phút (+ thời gian bù), nhả giữ chỗ ngân sách/kho. Đây là lớp dự phòng; service cũng tự chốt khi có người mở.
class ExpireMinigameAttempts extends Command
{
    protected $signature = 'minigame:expire-attempts';

    protected $description = 'Chốt các lượt Minigame quá giờ và nhả ngân sách đang giữ chỗ';

    public function handle(IngredientQuizService $quiz): int
    {
        $this->info('Đã chốt hết giờ: '.$quiz->expireDue());

        return self::SUCCESS;
    }
}
