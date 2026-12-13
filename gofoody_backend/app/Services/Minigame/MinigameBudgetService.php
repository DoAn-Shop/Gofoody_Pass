<?php

namespace App\Services\Minigame;

use App\Models\MinigameBudget;
use App\Models\MinigamePrize;
use Illuminate\Support\Carbon;

/**
 * Ngân sách tháng = trần tổng ('global') + trần từng trò (scope = slug). Mọi thay đổi chỉ gọi trong transaction
 * sau lock(), thứ tự khóa chung của Minigame: users → minigame_budgets → minigame_prizes → minigame_attempts.
 * Không có dòng ngân sách của tháng = không có thưởng. Mã hết hạn/đơn hủy không hoàn ngân sách; chỉ giữ chỗ chưa phát được nhả.
 */
class MinigameBudgetService
{
    public const TZ = 'Asia/Ho_Chi_Minh';

    public static function period(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->timezone(self::TZ)->format('Y-m');
    }

    /** @return array{0: ?MinigameBudget, 1: ?MinigameBudget} [global, trò chơi] đã khóa dòng */
    public function lock(string $slug, string $period): array
    {
        $rows = MinigameBudget::where('period', $period)->whereIn('scope', [MinigameBudget::GLOBAL, $slug])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('scope');

        return [$rows->get(MinigameBudget::GLOBAL), $rows->get($slug)];
    }

    /** @return array{0: ?MinigameBudget, 1: ?MinigameBudget} đọc không khóa (hiển thị) */
    public function peek(string $slug, string $period): array
    {
        $rows = MinigameBudget::where('period', $period)->whereIn('scope', [MinigameBudget::GLOBAL, $slug])->get()->keyBy('scope');

        return [$rows->get(MinigameBudget::GLOBAL), $rows->get($slug)];
    }

    public function canAfford(array $rows, int $cost): bool
    {
        [$global, $game] = $rows;

        return $global !== null && $game !== null && $global->remaining() >= $cost && $game->remaining() >= $cost;
    }

    // Quiz nhiều phần thưởng – lấy phần thưởng đầu tiên theo thứ tự đã sắp (sort_order, id) còn kho + còn ngân sách.
    public function firstAffordable(iterable $prizes, array $rows): ?MinigamePrize
    {
        foreach ($prizes as $prize) {
            if ($prize->hasStock() && $this->canAfford($rows, $prize->cost())) {
                return $prize;
            }
        }

        return null;
    }

    public function reserve(array $rows, int $cost): void
    {
        foreach ($rows as $row) {
            $row->reserved_amount += $cost;
            $row->save();
        }
    }

    public function release(array $rows, int $cost): void
    {
        foreach (array_filter($rows) as $row) {
            $row->reserved_amount = max(0, $row->reserved_amount - $cost);
            $row->save();
        }
    }

    // $fromReservation: quiz thắng chuyển giữ chỗ thành đã phát; vòng quay phát thẳng.
    public function issue(array $rows, int $cost, bool $fromReservation = false): void
    {
        foreach ($rows as $row) {
            if ($fromReservation) {
                $row->reserved_amount = max(0, $row->reserved_amount - $cost);
            }
            $row->issued_amount += $cost;
            $row->save();
        }
    }
}
