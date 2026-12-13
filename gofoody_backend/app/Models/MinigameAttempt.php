<?php

namespace App\Models;

use App\Enums\MinigameAttemptStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// questions chứa đáp án đúng: luôn ẩn khi serialize, API chỉ trả qua Resource đã lọc.
#[Fillable(['user_id', 'game_id', 'play_date', 'status', 'prize_id', 'prize_name', 'reward', 'reserved_amount', 'budget_period', 'coupon_id', 'score', 'questions', 'answers', 'started_at', 'expires_at', 'finished_at'])]
#[Hidden(['questions'])]
class MinigameAttempt extends Model
{
    protected function casts(): array
    {
        return [
            'play_date' => 'date:Y-m-d',
            'status' => MinigameAttemptStatus::class,
            'reward' => 'array',
            'reserved_amount' => 'integer',
            'score' => 'integer',
            'questions' => 'array',
            'answers' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(MinigameGame::class, 'game_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
