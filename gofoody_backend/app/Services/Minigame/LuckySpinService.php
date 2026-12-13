<?php

namespace App\Services\Minigame;

use App\Enums\MinigameAttemptStatus;
use App\Enums\MinigameGame as GameSlug;
use App\Exceptions\BusinessException;
use App\Models\MinigameAttempt;
use App\Models\MinigameBudget;
use App\Models\MinigamePrize;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * lucky_spin: server quyết định kết quả bằng CSPRNG (RandomSource), client không gửi prize/kết quả.
 * Kết quả ghi trong cùng transaction với phát mã; gọi lại (mất mạng, bấm hai lần, song song) trả lượt đã có, không phát thêm.
 * Phần thưởng hết kho/hết ngân sách → trọng số dồn sang ô "không trúng"; không còn phần thưởng nào → MINIGAME_OUT_OF_REWARDS, không mất lượt.
 */
class LuckySpinService
{
    public const NO_WIN_KEY = 'none';

    public function __construct(
        private readonly MinigameService $minigame,
        private readonly MinigameBudgetService $budgets,
        private readonly PersonalCouponIssuer $issuer,
        private readonly RandomSource $random,
    ) {}

    /** @return array{attempt: MinigameAttempt, already_played: bool} */
    public function spin(User $user): array
    {
        $game = $this->minigame->ensurePlayable($user, GameSlug::LuckySpin);

        try {
            return DB::transaction(function () use ($user, $game) {
                User::whereKey($user->id)->lockForUpdate()->first(); // tuần tự hóa các lượt của cùng khách
                $date = MinigameService::playDate();
                if ($existing = $this->minigame->todayAttempt($user, $game, $date)) {
                    return ['attempt' => $existing, 'already_played' => true];
                }

                $period = MinigameBudgetService::period();
                $rows = $this->budgets->lock(GameSlug::LuckySpin->value, $period);
                $prizes = MinigamePrize::where('game_id', $game->id)->where('is_active', true)->where('weight', '>', 0)
                    ->orderBy('id')->lockForUpdate()->get();
                $wheel = self::effectiveSlots($prizes, $rows, $this->minigame->winsToday($user, $date) >= MinigameService::DAILY_WIN_CAP);
                if ($wheel['slots'] === []) {
                    throw new BusinessException('MINIGAME_UNAVAILABLE', 409);
                }
                if ($wheel['out_of_rewards']) {
                    throw new BusinessException('MINIGAME_OUT_OF_REWARDS', 409);
                }

                $weights = array_column($wheel['slots'], 'weight');
                $slot = $wheel['slots'][self::pickIndex($weights, $this->random->int(0, array_sum($weights) - 1))];
                /** @var ?MinigamePrize $prize */
                $prize = $slot['prize'];
                $now = now();
                $attempt = MinigameAttempt::create([
                    'user_id' => $user->id, 'game_id' => $game->id, 'play_date' => $date,
                    'status' => MinigameAttemptStatus::Lost, 'budget_period' => $period,
                    'started_at' => $now, 'finished_at' => $now,
                ]);
                if ($prize !== null) {
                    $coupon = $this->issuer->issue($user, $prize->rewardSnapshot(), $prize->name);
                    $this->budgets->issue($rows, $prize->cost());
                    $prize->awarded_count++;
                    $prize->save();
                    $attempt->update([
                        'status' => MinigameAttemptStatus::Won, 'prize_id' => $prize->id, 'prize_name' => $prize->name,
                        'reward' => $prize->rewardSnapshot(), 'coupon_id' => $coupon->id,
                    ]);
                }

                return ['attempt' => $attempt, 'already_played' => false];
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Hai request song song cùng qua kiểm tra: UNIQUE(user_id, game_id, play_date) chặn lượt thứ hai.
            return ['attempt' => $this->minigame->todayAttempt($user, $game) ?? throw $e, 'already_played' => true];
        }
    }

    /**
     * Ô hiển thị và dùng để quay. Phần thưởng không khả dụng (hết kho, thiếu ngân sách, chạm trần ngày) → cộng trọng số vào ô "không trúng".
     *
     * @param  Collection<int, MinigamePrize>  $prizes  phần thưởng đang bật, weight > 0
     * @param  array{0: ?MinigameBudget, 1: ?MinigameBudget}  $budgets
     * @return array{slots: list<array{key: string, prize: ?MinigamePrize, weight: int}>, out_of_rewards: bool}
     */
    public static function effectiveSlots(Collection $prizes, array $budgets, bool $capReached): array
    {
        [$global, $game] = $budgets;
        $slots = [];
        $noWin = 0;
        $configuredReward = 0;
        foreach ($prizes as $prize) {
            if (! $prize->isReward()) {
                $noWin += $prize->weight;

                continue;
            }
            $configuredReward += $prize->weight;
            $cost = $prize->cost();
            $available = ! $capReached && $prize->hasStock() && $global !== null && $game !== null
                && $global->remaining() >= $cost && $game->remaining() >= $cost;
            if ($available) {
                $slots[] = ['key' => 'prize-'.$prize->id, 'prize' => $prize, 'weight' => $prize->weight];
            } else {
                $noWin += $prize->weight;
            }
        }
        $outOfRewards = $configuredReward > 0 && $slots === [];
        if ($noWin > 0) {
            $slots[] = ['key' => self::NO_WIN_KEY, 'prize' => null, 'weight' => $noWin];
        }

        return ['slots' => $slots, 'out_of_rewards' => $outOfRewards];
    }

    /** Hàm thuần: $roll trong [0, tổng trọng số - 1] → chỉ số ô. */
    public static function pickIndex(array $weights, int $roll): int
    {
        $acc = 0;
        foreach (array_values($weights) as $i => $w) {
            $acc += $w;
            if ($roll < $acc) {
                return $i;
            }
        }

        throw new \InvalidArgumentException('roll vượt tổng trọng số');
    }

    public static function slotKey(MinigameAttempt $attempt): string
    {
        return $attempt->prize_id ? 'prize-'.$attempt->prize_id : self::NO_WIN_KEY;
    }
}
