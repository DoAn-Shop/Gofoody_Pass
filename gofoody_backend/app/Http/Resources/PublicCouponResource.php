<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Chỉ các field khách cần để chọn mã. Không lộ id, used_count, usage_limit, is_active hay lượt của người khác.
// Cần my_usage_count từ CouponService::listPublic(); per_user_limit NULL = không giới hạn → chưa hết lượt.
class PublicCouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'value' => $this->value,
            'min_order_amount' => $this->min_order_amount,
            'max_discount_amount' => $this->max_discount_amount,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'per_user_limit' => $this->per_user_limit === null ? null : (int) $this->per_user_limit,
            'user_limit_reached' => $this->per_user_limit !== null && (int) $this->my_usage_count >= (int) $this->per_user_limit,
            // Hạng tối thiểu (null = mọi hạng); tier_locked do listPublic() gắn theo hạng hiện tại của khách.
            'min_tier' => $this->min_tier?->value,
            'min_tier_label' => $this->min_tier?->label(),
            'tier_locked' => (bool) $this->tier_locked,
        ];
    }
}
