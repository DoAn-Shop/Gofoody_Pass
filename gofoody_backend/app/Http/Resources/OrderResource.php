<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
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
            'reserved_until' => $this->reserved_until?->toIso8601String(),
            'next_action' => $this->status === OrderStatus::PendingPayment ? 'pay_'.$this->payment_method->value : 'view_order',
        ];
    }
}
