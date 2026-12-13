<?php

namespace App\Http\Resources;

use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// "Voucher đã trúng" trong Trung tâm Minigame (không phải ví voucher chung). Chỉ mã của chính khách.
class MinigameRewardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'attempt_id' => $this->id,
            'game' => $this->game->slug,
            'game_name' => $this->game->name,
            'won_at' => $this->finished_at?->toIso8601String(),
            'coupon' => $this->coupon ? self::couponSummary($this->coupon) : null,
        ];
    }

    public static function couponSummary(Coupon $c): array
    {
        $status = match (true) {
            ! $c->is_active => 'disabled',
            $c->usage_limit !== null && $c->used_count >= $c->usage_limit => 'used',
            now()->gt($c->ends_at) => 'expired',
            default => 'available',
        };

        return [
            'code' => $c->code,
            'name' => $c->name,
            'type' => $c->type->value,
            'value' => $c->value,
            'max_discount_amount' => $c->max_discount_amount,
            'min_order_amount' => $c->min_order_amount,
            'ends_at' => $c->ends_at->toIso8601String(),
            'status' => $status,
        ];
    }
}
