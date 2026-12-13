<?php

namespace App\Services\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use App\Enums\OrderStatus;
use App\Enums\SettingType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\MinigameAttempt;
use App\Models\MinigameAuditLog;
use App\Models\MinigameGame;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Phần dùng chung của Trung tâm Minigame: công tắc, điều kiện chơi, ngày chơi (Asia/Ho_Chi_Minh), trần 2 voucher/ngày.
 * Công tắc tổng nằm ở settings.minigame_enabled; KHÔNG có dòng = TẮT (migration không tự bật, không thêm vào EDITABLE).
 */
class MinigameService
{
    public const SETTING_KEY = 'minigame_enabled';

    public const DAILY_WIN_CAP = 2;

    public static function playDate(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->timezone(MinigameBudgetService::TZ)->toDateString();
    }

    // Mốc reset lượt: 00:00 ngày hôm sau theo giờ Việt Nam.
    public static function resetsAt(): Carbon
    {
        return now()->copy()->timezone(MinigameBudgetService::TZ)->addDay()->startOfDay();
    }

    public function globalEnabled(): bool
    {
        $setting = Setting::find(self::SETTING_KEY);

        return $setting !== null && filter_var($setting->value, FILTER_VALIDATE_BOOL);
    }

    public function setGlobalEnabled(bool $on, User $by): void
    {
        $before = $this->globalEnabled();
        Setting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => $on ? '1' : '0', 'type' => SettingType::Bool, 'is_public' => false]);
        if ($before !== $on) {
            MinigameAuditLog::record($by, 'center.toggled', 'center', null, ['is_enabled' => ['from' => $before, 'to' => $on]]);
        }
    }

    public function game(GameSlug $slug): MinigameGame
    {
        return MinigameGame::where('slug', $slug->value)->firstOrFail();
    }

    // Khách đang hoạt động, có ít nhất 1 đơn hoàn tất. Không yêu cầu VIP/OTP. Route đã chặn sai vai trò/khóa; kiểm lại ở đây.
    public function isEligible(User $user): bool
    {
        return $user->role === UserRole::Customer && $user->status === UserStatus::Active
            && Order::where('user_id', $user->id)->where('status', OrderStatus::Completed->value)->exists();
    }

    public function ensurePlayable(User $user, GameSlug $slug): MinigameGame
    {
        $game = $this->game($slug);
        if (! $this->globalEnabled()) {
            throw new BusinessException('MINIGAME_DISABLED', 409);
        }
        // Trung tâm tắt → DISABLED; riêng trò tắt → UNAVAILABLE.
        if (! $game->is_enabled) {
            throw new BusinessException('MINIGAME_UNAVAILABLE', 409);
        }
        if (! $this->isEligible($user)) {
            throw new BusinessException('MINIGAME_NOT_ELIGIBLE', 403);
        }

        return $game;
    }

    // Voucher đã trúng + đang giữ chỗ trong ngày (mọi trò).
    public function winsToday(User $user, string $playDate): int
    {
        return MinigameAttempt::where('user_id', $user->id)->where('play_date', $playDate)
            ->where(fn ($q) => $q->where('status', MinigameAttemptStatus::Won->value)
                ->orWhere(fn ($w) => $w->where('status', MinigameAttemptStatus::InProgress->value)->where('reserved_amount', '>', 0)))
            ->count();
    }

    public function todayAttempt(User $user, MinigameGame $game, ?string $playDate = null): ?MinigameAttempt
    {
        return MinigameAttempt::where('user_id', $user->id)->where('game_id', $game->id)
            ->where('play_date', $playDate ?? self::playDate())->first();
    }
}
