<?php

namespace App\Http\Resources;

use App\Enums\MinigameAttemptStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Không bao giờ trả correct_index khi lượt đang làm. Sau khi chốt mới trả điểm, đáp án đúng và voucher (nếu thắng).
class MinigameQuizAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $finished = $this->status !== MinigameAttemptStatus::InProgress;
        $answers = $this->answers ?? [];

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'play_date' => $this->play_date->toDateString(),
            'started_at' => $this->started_at->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'questions' => collect($this->questions ?? [])->values()->map(fn (array $q, int $i) => [
                'question' => $q['question'],
                'options' => $q['options'],
            ] + ($finished ? ['correct_index' => $q['correct_index'], 'selected_index' => $answers[$i] ?? null] : []))->all(),
            'score' => $finished ? $this->score : null,
            'win_threshold' => $this->game->win_threshold,
            'passed' => $this->status === MinigameAttemptStatus::Won,
            'reward_label' => $this->prize_name,
            'coupon' => $this->status === MinigameAttemptStatus::Won && $this->coupon ? MinigameRewardResource::couponSummary($this->coupon) : null,
        ];
    }
}
