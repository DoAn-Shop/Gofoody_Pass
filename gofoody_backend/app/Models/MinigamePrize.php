<?php

namespace App\Models;

use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// awarded_count / reserved_count chỉ đổi trong transaction của service, không fillable.
#[Fillable(['game_id', 'name', 'coupon_type', 'value', 'max_discount_amount', 'min_order_amount', 'valid_days', 'weight', 'stock', 'sort_order', 'is_active'])]
class MinigamePrize extends Model
{
    protected function casts(): array
    {
        return [
            'coupon_type' => CouponType::class,
            'value' => 'integer',
            'max_discount_amount' => 'integer',
            'min_order_amount' => 'integer',
            'valid_days' => 'integer',
            'weight' => 'integer',
            'stock' => 'integer',
            'awarded_count' => 'integer',
            'reserved_count' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(MinigameGame::class, 'game_id');
    }

    public function isReward(): bool
    {
        return $this->coupon_type !== null;
    }

    // Chi phí ngân sách = mức giảm tối đa cam kết. Loại phần trăm bắt buộc có trần (Admin validate).
    public function cost(): int
    {
        if (! $this->isReward()) {
            return 0;
        }

        return $this->coupon_type->isPercent() ? (int) $this->max_discount_amount : (int) $this->value;
    }

    public function hasStock(): bool
    {
        return $this->stock === null || $this->awarded_count + $this->reserved_count < $this->stock;
    }

    /** Ảnh chụp cấu hình để mã phát sau này không phụ thuộc chỉnh sửa của Admin. */
    public function rewardSnapshot(): array
    {
        return [
            'coupon_type' => $this->coupon_type->value,
            'value' => $this->value,
            'max_discount_amount' => $this->max_discount_amount,
            'min_order_amount' => $this->min_order_amount,
            'valid_days' => $this->valid_days,
        ];
    }
}
