<?php

namespace App\Services\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use App\Models\MinigameAttempt;
use App\Models\MinigameGame;
use App\Models\MinigamePrize;
use App\Models\MinigameQuizQuestion;
use App\Models\User;

// Dữ liệu màn Trung tâm Minigame (GET /minigame). Chỉ đọc, xác suất hiển thị là xác suất hiệu lực tại thời điểm gọi.
class MinigameHubService
{
    public function __construct(
        private readonly MinigameService $minigame,
        private readonly MinigameBudgetService $budgets,
        private readonly IngredientQuizService $quiz,
    ) {}

    public function overview(User $user): array
    {
        $this->quiz->expireDue($user);
        $date = MinigameService::playDate();
        $eligible = $this->minigame->isEligible($user);
        $capReached = $this->minigame->winsToday($user, $date) >= MinigameService::DAILY_WIN_CAP;
        $period = MinigameBudgetService::period();

        $games = [];
        foreach (GameSlug::cases() as $slug) {
            $game = MinigameGame::where('slug', $slug->value)->first();
            if (! $game) {
                continue;
            }
            $today = $this->minigame->todayAttempt($user, $game, $date);
            $active = MinigameAttempt::where('user_id', $user->id)->where('game_id', $game->id)
                ->where('status', MinigameAttemptStatus::InProgress->value)->first();
            $entry = [
                'slug' => $slug->value,
                'name' => $game->name,
                'is_enabled' => $game->is_enabled,
                'played_today' => $today !== null && $today->status !== MinigameAttemptStatus::InProgress,
                'today' => $today ? self::attemptSummary($today) : null,
            ];
            $entry += $slug === GameSlug::LuckySpin
                ? $this->spinInfo($game, $period, $capReached)
                : $this->quizInfo($game, $period, $capReached, $active);
            $games[] = $entry;
        }

        return [
            'enabled' => $this->minigame->globalEnabled(),
            'eligible' => $eligible,
            'ineligible_reason' => $eligible ? null : 'no_completed_order',
            'play_date' => $date,
            'server_time' => now()->toIso8601String(),
            'resets_at' => MinigameService::resetsAt()->toIso8601String(),
            'daily_win_cap' => MinigameService::DAILY_WIN_CAP,
            'games' => $games,
        ];
    }

    public static function attemptSummary(MinigameAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'status' => $attempt->status->value,
            'won' => $attempt->status === MinigameAttemptStatus::Won,
            'prize_name' => $attempt->status === MinigameAttemptStatus::Won ? $attempt->prize_name : null,
            'score' => $attempt->score,
            'coupon_code' => $attempt->status === MinigameAttemptStatus::Won ? $attempt->coupon?->code : null,
        ];
    }

    private function spinInfo(MinigameGame $game, string $period, bool $capReached): array
    {
        $prizes = MinigamePrize::where('game_id', $game->id)->where('is_active', true)->where('weight', '>', 0)->orderBy('id')->get();
        $wheel = LuckySpinService::effectiveSlots($prizes, $this->budgets->peek(GameSlug::LuckySpin->value, $period), $capReached);
        $total = array_sum(array_column($wheel['slots'], 'weight'));
        $slots = array_map(fn (array $s) => [
            'key' => $s['key'],
            'label' => $s['prize']?->name ?? __('api.minigame.no_win'),
            'is_reward' => $s['prize'] !== null,
            'probability' => $total > 0 ? round($s['weight'] / $total, 4) : 0,
            // Chỉ để hiển thị thể lệ (hạn + đơn tối thiểu của voucher); ô không trúng = null.
            'valid_days' => $s['prize']?->valid_days,
            'min_order_amount' => $s['prize']?->min_order_amount,
        ], $wheel['slots']);

        return ['slots' => $slots, 'out_of_rewards' => $wheel['out_of_rewards']];
    }

    private function quizInfo(MinigameGame $game, string $period, bool $capReached, ?MinigameAttempt $active): array
    {
        // Cùng quy tắc chọn với IngredientQuizService::start (MinigameBudgetService::firstAffordable).
        $prizes = MinigamePrize::where('game_id', $game->id)->where('is_active', true)->whereNotNull('coupon_type')
            ->orderBy('sort_order')->orderBy('id')->get();
        $rows = $this->budgets->peek(GameSlug::IngredientQuiz->value, $period);
        $prize = $this->budgets->firstAffordable($prizes, $rows);
        $ready = $prizes->isNotEmpty()
            && MinigameQuizQuestion::where('is_active', true)->count() >= IngredientQuizService::QUESTION_COUNT;
        $affordable = $prize !== null && ! $capReached;
        $prize ??= $prizes->first(); // hết thưởng vẫn hiện tên phần thưởng đầu tiên

        return [
            'active_attempt_id' => $active?->id,
            'question_count' => IngredientQuizService::QUESTION_COUNT,
            'time_limit_minutes' => IngredientQuizService::TIME_LIMIT_MINUTES,
            'win_threshold' => $game->win_threshold ?? IngredientQuizService::DEFAULT_THRESHOLD,
            'reward_label' => $prize?->name,
            'out_of_rewards' => $active === null && (! $ready || ! $affordable),
        ];
    }
}
