<?php

namespace App\Services\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use App\Exceptions\BusinessException;
use App\Models\MinigameAttempt;
use App\Models\MinigameGame;
use App\Models\MinigamePrize;
use App\Models\MinigameQuizQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * ingredient_quiz: 5 câu × 4 phương án, đúng ≥ win_threshold (mặc định 4) thì trúng voucher.
 * Bắt đầu lượt = giữ chỗ ngân sách + kho phần thưởng TRƯỚC khi tạo lượt; thắng → chuyển thành đã phát, thua/hết giờ → nhả.
 * Câu hỏi + đáp án chụp vào lượt (Admin sửa sau không ảnh hưởng). Server chấm điểm và kiểm 15 phút.
 * Lượt hết giờ được chốt khi khách mở lại/nộp, khi Admin xem lịch sử và bằng lệnh minigame:expire-attempts (không chỉ dựa cron).
 */
class IngredientQuizService
{
    public const QUESTION_COUNT = 5;

    public const OPTION_COUNT = 4;

    public const TIME_LIMIT_MINUTES = 15;

    // Bù độ trễ mạng khi nộp sát giờ; hết khoảng này lượt bị chốt hết giờ.
    public const SUBMIT_GRACE_SECONDS = 15;

    public const DEFAULT_THRESHOLD = 4;

    public function __construct(
        private readonly MinigameService $minigame,
        private readonly MinigameBudgetService $budgets,
        private readonly PersonalCouponIssuer $issuer,
        private readonly RandomSource $random,
    ) {}

    /** Bắt đầu lượt mới hoặc trả lượt đang làm / đã chơi hôm nay. */
    public function start(User $user): MinigameAttempt
    {
        $this->expireDue($user);
        // Trò tắt thường chỉ chặn lượt mới: lượt đang làm (đã giữ chỗ ngân sách) vẫn làm tiếp trong hạn.
        // Trung tâm tắt = dừng khẩn cấp: ensurePlayable chặn cả lượt dở; lượt đó hết hạn thì nhả giữ chỗ.
        $pending = MinigameAttempt::where('user_id', $user->id)->where('game_id', $this->minigame->game(GameSlug::IngredientQuiz)->id)
            ->where('status', MinigameAttemptStatus::InProgress->value)->first();
        if ($pending && $this->minigame->globalEnabled()) {
            return $pending;
        }
        $game = $this->minigame->ensurePlayable($user, GameSlug::IngredientQuiz);

        try {
            return DB::transaction(function () use ($user, $game) {
                User::whereKey($user->id)->lockForUpdate()->first();
                // Khóa chia sẻ dòng trò: Admin đổi ngưỡng (khóa ghi) phải chờ, không chen được giữa kiểm tra và tạo lượt.
                MinigameGame::whereKey($game->id)->sharedLock()->first();
                // Lượt bắt đầu trước nửa đêm vẫn làm tiếp được trong 15 phút (tính cho ngày bắt đầu).
                $active = MinigameAttempt::where('user_id', $user->id)->where('game_id', $game->id)
                    ->where('status', MinigameAttemptStatus::InProgress->value)->first();
                if ($active) {
                    return $active;
                }
                $date = MinigameService::playDate();
                if ($today = $this->minigame->todayAttempt($user, $game, $date)) {
                    return $today;
                }

                $ids = MinigameQuizQuestion::where('is_active', true)->orderBy('id')->pluck('id')->all();
                $period = MinigameBudgetService::period();
                $rows = $this->budgets->lock(GameSlug::IngredientQuiz->value, $period);
                $prizes = MinigamePrize::where('game_id', $game->id)->where('is_active', true)->whereNotNull('coupon_type')
                    ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
                if (count($ids) < self::QUESTION_COUNT || $prizes->isEmpty()) {
                    throw new BusinessException('MINIGAME_UNAVAILABLE', 409);
                }
                $prize = $this->budgets->firstAffordable($prizes, $rows);
                if ($prize === null || $this->minigame->winsToday($user, $date) >= MinigameService::DAILY_WIN_CAP) {
                    throw new BusinessException('MINIGAME_OUT_OF_REWARDS', 409);
                }
                $cost = $prize->cost();

                $questions = MinigameQuizQuestion::whereIn('id', $this->pick($ids, self::QUESTION_COUNT))->get()->shuffle()
                    ->map(fn (MinigameQuizQuestion $q) => ['id' => $q->id, 'question' => $q->question, 'options' => array_values($q->options), 'correct_index' => $q->correct_index])
                    ->values()->all();
                $this->budgets->reserve($rows, $cost);
                $prize->reserved_count++;
                $prize->save();
                $now = now();

                return MinigameAttempt::create([
                    'user_id' => $user->id, 'game_id' => $game->id, 'play_date' => $date,
                    'status' => MinigameAttemptStatus::InProgress, 'prize_id' => $prize->id, 'prize_name' => $prize->name,
                    'reward' => $prize->rewardSnapshot(), 'reserved_amount' => $cost, 'budget_period' => $period,
                    'questions' => $questions, 'started_at' => $now, 'expires_at' => $now->copy()->addMinutes(self::TIME_LIMIT_MINUTES),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return $this->minigame->todayAttempt($user, $game) ?? throw $e;
        }
    }

    public function find(User $user, int $id): MinigameAttempt
    {
        $this->expireDue($user);

        return $this->owned($user, $id);
    }

    /**
     * Client chỉ gửi lựa chọn (null = bỏ trống). Nộp lại / nộp sau khi đã chốt → trả kết quả đã lưu, không chấm lại.
     *
     * @param  list<?int>  $answers
     */
    public function submit(User $user, int $id, array $answers): MinigameAttempt
    {
        $attempt = $this->owned($user, $id);
        if ($attempt->status !== MinigameAttemptStatus::InProgress) {
            return $attempt;
        }
        if (! $this->minigame->globalEnabled()) {
            throw new BusinessException('MINIGAME_DISABLED', 409); // dừng khẩn cấp: không phát thêm voucher
        }

        return DB::transaction(function () use ($user, $attempt, $answers) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $rows = $this->budgets->lock(GameSlug::IngredientQuiz->value, $attempt->budget_period);
            $prize = MinigamePrize::whereKey($attempt->prize_id)->lockForUpdate()->first();
            $attempt = MinigameAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if ($attempt->status !== MinigameAttemptStatus::InProgress) {
                return $attempt;
            }
            if (now()->gt($attempt->expires_at->copy()->addSeconds(self::SUBMIT_GRACE_SECONDS))) {
                return $this->finalizeExpired($attempt, $rows, $prize);
            }

            $score = 0;
            foreach ($attempt->questions as $i => $q) {
                if (($answers[$i] ?? null) === $q['correct_index']) {
                    $score++;
                }
            }
            $threshold = $attempt->game->win_threshold ?? self::DEFAULT_THRESHOLD;
            $cost = $attempt->reserved_amount;
            $data = ['score' => $score, 'answers' => array_values($answers), 'reserved_amount' => 0, 'finished_at' => now()];

            if ($score >= $threshold) {
                $this->budgets->issue($rows, $cost, fromReservation: true);
                if ($prize) {
                    $prize->reserved_count = max(0, $prize->reserved_count - 1);
                    $prize->awarded_count++;
                    $prize->save();
                }
                $coupon = $this->issuer->issue($user, $attempt->reward, (string) $attempt->prize_name);
                $attempt->update([...$data, 'status' => MinigameAttemptStatus::Won, 'coupon_id' => $coupon->id]);
            } else {
                $this->releaseReservation($attempt, $rows, $prize);
                $attempt->update([...$data, 'status' => MinigameAttemptStatus::Lost]);
            }

            return $attempt;
        }, 3);
    }

    /** Chốt các lượt quá giờ (+ thời gian bù), nhả giữ chỗ. $user = null: toàn hệ thống (lệnh định kỳ, trang Admin). */
    public function expireDue(?User $user = null): int
    {
        $due = MinigameAttempt::where('status', MinigameAttemptStatus::InProgress->value)
            ->where('expires_at', '<', now()->subSeconds(self::SUBMIT_GRACE_SECONDS))
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->get(['id', 'budget_period', 'prize_id']);

        $count = 0;
        foreach ($due as $row) {
            $done = DB::transaction(function () use ($row) {
                $rows = $this->budgets->lock(GameSlug::IngredientQuiz->value, $row->budget_period);
                $prize = MinigamePrize::whereKey($row->prize_id)->lockForUpdate()->first();
                $attempt = MinigameAttempt::whereKey($row->id)->lockForUpdate()->first();
                if ($attempt->status !== MinigameAttemptStatus::InProgress) {
                    return false;
                }
                $this->finalizeExpired($attempt, $rows, $prize);

                return true;
            }, 3);
            $count += (int) $done;
        }

        return $count;
    }

    private function finalizeExpired(MinigameAttempt $attempt, array $rows, ?MinigamePrize $prize): MinigameAttempt
    {
        $this->releaseReservation($attempt, $rows, $prize);
        $attempt->update(['status' => MinigameAttemptStatus::Expired, 'reserved_amount' => 0, 'finished_at' => now()]);

        return $attempt;
    }

    private function releaseReservation(MinigameAttempt $attempt, array $rows, ?MinigamePrize $prize): void
    {
        $this->budgets->release($rows, $attempt->reserved_amount);
        if ($prize && $attempt->reserved_amount > 0) {
            $prize->reserved_count = max(0, $prize->reserved_count - 1);
            $prize->save();
        }
    }

    /** Chọn $n phần tử khác nhau (Fisher–Yates từng phần) bằng RandomSource. */
    private function pick(array $ids, int $n): array
    {
        $count = count($ids);
        for ($i = 0; $i < $n; $i++) {
            $j = $this->random->int($i, $count - 1);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }

        return array_slice($ids, 0, $n);
    }

    private function owned(User $user, int $id): MinigameAttempt
    {
        $attempt = MinigameAttempt::whereKey($id)->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('slug', GameSlug::IngredientQuiz->value))->first();

        return $attempt ?? throw (new ModelNotFoundException)->setModel(MinigameAttempt::class);
    }
}
