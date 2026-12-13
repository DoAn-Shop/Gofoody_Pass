<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Một phần tử GET /orders. items_sum_quantity và first_item_image do OrderService::list() nạp sẵn (không N+1).
class OrderListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'total' => $this->total,
            'item_count' => (int) $this->items_sum_quantity, // tổng quantity, cùng nghĩa item_count của giỏ
            'first_item_image' => $this->first_item_image,
            'reserved_until' => $this->reserved_until?->toIso8601String(), // chỉ để hiển thị, có trả được không vẫn do backend quyết
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
