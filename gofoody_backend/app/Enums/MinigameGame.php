<?php

namespace App\Enums;

// Registry trò chơi theo slug. Thêm trò mới = thêm case + một service xử lý + dòng minigame_games;
// không có engine chung (chỉ điểm mở rộng).
enum MinigameGame: string
{
    use HasLabel;

    case LuckySpin = 'lucky_spin';
    case IngredientQuiz = 'ingredient_quiz';
}
