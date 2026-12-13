<?php

namespace App\Models;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Enums\VipTier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// used_count tăng trong transaction tạo đơn, không fillable
#[Fillable(['code', 'name', 'type', 'value', 'min_order_amount', 'max_discount_amount', 'starts_at', 'ends_at', 'usage_limit', 'per_user_limit', 'scope', 'category_id', 'is_active', 'is_public', 'min_tier'])]
class Coupon extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'scope' => CouponScope::class,
            'value' => 'integer',
            'min_order_amount' => 'integer',
            'max_discount_amount' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'min_tier' => VipTier::class, // NULL = mọi hạng
            'owner_user_id' => 'integer', // NULL = mã chung; không fillable, chỉ PersonalCouponIssuer gán
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id')->withTrashed();
    }

    /**
     * Nhóm chương trình trên web quản trị, suy ra từ dữ liệu (không có cột riêng):
     * minigame = mã cá nhân (owner_user_id); vip = có điều kiện hạng (min_tier); general = còn lại (min_tier NULL = mọi hạng, không phải VIP).
     */
    public function program(): string
    {
        return match (true) {
            $this->owner_user_id !== null => 'minigame',
            $this->min_tier !== null => 'vip',
            default => 'general',
        };
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }
}
