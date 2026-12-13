<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Services\Delivery\CashCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// GET /shipper/orders/{id}: chỉ thông tin cần để giao, không email/lịch sử đơn khác của khách.
// Cần nạp sẵn items, statusHistories và deliveryAssignments (chỉ assignment active của chính shipper).
class ShipperOrderDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $mine = $this->deliveryAssignments->isNotEmpty();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method->value,
            'items' => $this->items->map(fn (OrderItem $i) => [
                'name' => $i->product_name,
                'unit' => $i->unit_name,
                'quantity' => $i->quantity,
            ])->all(),
            'shipping' => [
                'receiver_name' => $this->receiver_name,
                'receiver_phone' => $this->receiver_phone,
                'address' => $this->shipping_address,
                'address_note' => $this->address_note,
                'lat' => $this->shipping_lat,
                'lng' => $this->shipping_lng,
                'distance_km' => $this->distance_km,
            ],
            'total' => $this->total,
            'cod_amount' => $this->resource->codAmount(),
            'cash_collection' => CashCollection::for($this->resource),
            'note' => $this->note,
            'timeline' => $this->statusHistories->sortBy('id')->values()->map(fn (OrderStatusHistory $h) => [
                'status' => $h->to_status->value,
                'label' => $h->to_status->label(),
                'at' => $h->created_at->toIso8601String(),
                'note' => $h->note,
            ])->all(),
            'actions' => [
                'can_pick_up' => $mine && $this->status === OrderStatus::AssignedToShipper,
                'can_start' => $mine && $this->status === OrderStatus::ShipperReceived,
                'can_verify_otp' => $mine && $this->status === OrderStatus::Delivering,
                'can_fail' => $mine && in_array($this->status, [OrderStatus::ShipperReceived, OrderStatus::Delivering], true),
            ],
            'maps_url' => $this->shipping_lat === null || $this->shipping_lng === null ? null
                : "https://www.google.com/maps/dir/?api=1&destination={$this->shipping_lat},{$this->shipping_lng}",
        ];
    }
}
