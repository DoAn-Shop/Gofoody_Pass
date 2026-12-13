<?php

namespace App\Services\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use App\Models\MinigameAttempt;
use App\Models\MinigameAuditLog;
use App\Models\MinigameBudget;
use App\Models\MinigameGame;
use App\Models\MinigamePrize;
use App\Models\MinigameQuizQuestion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cấu hình Minigame trên web quản trị (chỉ Admin). Mọi thay đổi ghi minigame_audit_logs.
 * Ngân sách: khóa dòng rồi mới so trần với đã phát + đang giữ chỗ; không có thao tác đặt lại số đã phát.
 */
class AdminMinigameService
{
    public function __construct(private readonly MinigameService $minigame) {}

    /** @return list<string> tháng được phép cấu hình: tháng này và tháng sau */
    public static function editablePeriods(): array
    {
        $now = now()->timezone(MinigameBudgetService::TZ);

        return [$now->format('Y-m'), $now->copy()->startOfMonth()->addMonth()->format('Y-m')];
    }

    public function setGlobal(bool $on, User $actor): void
    {
        $this->minigame->setGlobalEnabled($on, $actor);
    }

    public function setGameEnabled(MinigameGame $game, bool $on, User $actor): void
    {
        if ($on && ($error = $this->configError($game))) {
            throw ValidationException::withMessages(['game' => $error]);
        }
        $game->update(['is_enabled' => $on]);
        MinigameAuditLog::record($actor, 'game.toggled', 'game', $game->id, ['is_enabled' => $on]);
    }

    /** Lý do chưa bật được trò (null = hợp lệ). Ngân sách không bắt buộc: thiếu ngân sách khách thấy "tạm hết thưởng". */
    public function configError(MinigameGame $game): ?string
    {
        $rewards = $game->prizes()->where('is_active', true)->whereNotNull('coupon_type');

        return match ($game->slug) {
            GameSlug::LuckySpin->value => (clone $rewards)->where('weight', '>', 0)->exists()
                ? null : __('api.minigame.enable_spin_invalid'),
            GameSlug::IngredientQuiz->value => MinigameQuizQuestion::where('is_active', true)->count() >= IngredientQuizService::QUESTION_COUNT && $rewards->exists()
                ? null : __('api.minigame.enable_quiz_invalid', ['count' => IngredientQuizService::QUESTION_COUNT]),
            default => null,
        };
    }

    /**
     * Ngưỡng không chụp vào lượt (submit đọc ngưỡng hiện tại) nên không cho đổi khi còn lượt quiz chưa hết hạn + ân hạn.
     * Khóa ghi dòng trò; IngredientQuizService::start khóa chia sẻ cùng dòng → không có lượt mới chen giữa.
     */
    public function setThreshold(MinigameGame $game, int $threshold, User $actor): void
    {
        DB::transaction(function () use ($game, $threshold, $actor) {
            $locked = MinigameGame::whereKey($game->id)->lockForUpdate()->firstOrFail();
            if (($locked->win_threshold ?? IngredientQuizService::DEFAULT_THRESHOLD) === $threshold) {
                return; // form gửi kèm ngưỡng cũ (vd. khi bật/tắt) → không đổi gì
            }
            $active = MinigameAttempt::where('game_id', $game->id)->where('status', MinigameAttemptStatus::InProgress->value)
                ->where('expires_at', '>=', now()->subSeconds(IngredientQuizService::SUBMIT_GRACE_SECONDS))
                ->sharedLock()->exists();
            if ($active) {
                throw ValidationException::withMessages(['win_threshold' => __('api.minigame.threshold_locked')]);
            }
            $locked->update(['win_threshold' => $threshold]);
            MinigameAuditLog::record($actor, 'game.threshold', 'game', $game->id, ['win_threshold' => $threshold]);
        }, 3);
    }

    public function saveBudget(string $scope, string $period, int $cap, User $actor): MinigameBudget
    {
        try {
            return $this->saveBudgetOnce($scope, $period, $cap, $actor);
        } catch (UniqueConstraintViolationException) {
            // Lần lưu đầu của kỳ: dòng chưa có nên khóa không chặn được request song song → UNIQUE(scope, period).
            // Thử lại đúng 1 lần: dòng đã có, lần này khóa được và so trần với đã phát + giữ chỗ như thường.
            return $this->saveBudgetOnce($scope, $period, $cap, $actor);
        }
    }

    private function saveBudgetOnce(string $scope, string $period, int $cap, User $actor): MinigameBudget
    {
        return DB::transaction(function () use ($scope, $period, $cap, $actor) {
            $budget = MinigameBudget::where('scope', $scope)->where('period', $period)->lockForUpdate()->first();
            $used = $budget ? $budget->issued_amount + $budget->reserved_amount : 0;
            if ($cap < $used) {
                throw ValidationException::withMessages(['cap_amount' => __('api.minigame.cap_below_used', ['used' => number_format($used, 0, ',', '.')])]);
            }
            $before = $budget?->cap_amount;
            $budget ??= new MinigameBudget(['scope' => $scope, 'period' => $period]);
            $budget->cap_amount = $cap;
            $budget->save();
            MinigameAuditLog::record($actor, 'budget.saved', 'budget', $budget->id, ['scope' => $scope, 'period' => $period, 'from' => $before, 'to' => $cap]);

            return $budget;
        }, 3);
    }

    public function savePrize(MinigameGame $game, ?int $id, array $data, User $actor): MinigamePrize
    {
        return DB::transaction(function () use ($game, $id, $data, $actor) {
            MinigameGame::whereKey($game->id)->lockForUpdate()->firstOrFail(); // khóa dòng trò trước prize, cùng thứ tự với start() → tránh deadlock
            $prize = $id ? MinigamePrize::where('game_id', $game->id)->lockForUpdate()->findOrFail($id) : new MinigamePrize(['game_id' => $game->id]);
            if (($data['stock'] ?? null) !== null && (int) $data['stock'] < $prize->awarded_count + $prize->reserved_count) {
                throw ValidationException::withMessages(['stock' => __('api.coupon.limit_below_used', ['used' => $prize->awarded_count + $prize->reserved_count])]);
            }
            $prize->fill($data)->save();
            MinigameAuditLog::record($actor, $id ? 'prize.updated' : 'prize.created', 'prize', $prize->id, $data);
            $this->disableIfInvalid($game, $actor);

            return $prize;
        }, 3);
    }

    // Đã có lượt trỏ tới (trúng hoặc đang giữ chỗ) thì chỉ được Tắt, giữ lịch sử.
    public function deletePrize(MinigameGame $game, int $id, User $actor): void
    {
        DB::transaction(function () use ($game, $id, $actor) {
            MinigameGame::whereKey($game->id)->lockForUpdate()->firstOrFail(); // cùng thứ tự khóa với start()
            $prize = MinigamePrize::where('game_id', $game->id)->lockForUpdate()->findOrFail($id);
            if ($prize->awarded_count > 0 || $prize->reserved_count > 0 || MinigameAttempt::where('prize_id', $prize->id)->exists()) {
                throw ValidationException::withMessages(['prize' => __('api.minigame.prize_in_use')]);
            }
            $prize->delete();
            MinigameAuditLog::record($actor, 'prize.deleted', 'prize', $id, ['name' => $prize->name]);
            $this->disableIfInvalid($game, $actor);
        }, 3);
    }

    // Lượt đã chơi giữ ảnh chụp câu hỏi trong minigame_attempts.questions nên xóa câu hỏi không làm hỏng lịch sử.
    public function saveQuestion(?int $id, array $data, User $actor): MinigameQuizQuestion
    {
        $question = $id ? MinigameQuizQuestion::findOrFail($id) : new MinigameQuizQuestion;
        $question->fill($data)->save();
        MinigameAuditLog::record($actor, $id ? 'question.updated' : 'question.created', 'question', $question->id, $data);
        $this->disableIfInvalid($this->minigame->game(GameSlug::IngredientQuiz), $actor);

        return $question;
    }

    public function deleteQuestion(int $id, User $actor): void
    {
        $question = MinigameQuizQuestion::findOrFail($id);
        $question->delete();
        MinigameAuditLog::record($actor, 'question.deleted', 'question', $id, ['question' => $question->question]);
        $this->disableIfInvalid($this->minigame->game(GameSlug::IngredientQuiz), $actor);
    }

    public function attempts(array $filters): LengthAwarePaginator
    {
        $keyword = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return MinigameAttempt::query()
            ->with(['user:id,name,email,phone', 'game:id,slug,name', 'coupon:id,code'])
            ->when($filters['game'] ?? null, fn ($q, $slug) => $q->whereHas('game', fn ($g) => $g->where('slug', $slug)))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('play_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('play_date', '<=', $to))
            ->when($keyword !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();
    }

    // Sửa/xóa làm cấu hình không còn hợp lệ thì tự tắt trò, tránh khách gặp lỗi "chưa sẵn sàng".
    private function disableIfInvalid(MinigameGame $game, User $actor): void
    {
        if ($game->fresh()->is_enabled && $this->configError($game)) {
            $game->update(['is_enabled' => false]);
            MinigameAuditLog::record($actor, 'game.auto_disabled', 'game', $game->id, ['reason' => 'invalid_config']);
        }
    }
}
