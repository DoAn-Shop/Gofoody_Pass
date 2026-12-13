<?php

namespace App\Http\Resources;

use App\Services\Delivery\CashCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

// Một phần tử GET /shipper/orders. items_sum_quantity, assigned_at do DeliveryService::listForShipper() nạp sẵn.
class ShipperOrderListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'receiver_name' => $this->receiver_name,
            'address' => $this->shipping_address,
            'distance_km' => $this->distance_km,
            'total' => $this->total,
            'payment_method' => $this->payment_method->value,
            'cod_amount' => $this->resource->codAmount(),
            'cash_collection' => CashCollection::for($this->resource),
            'item_count' => (int) $this->items_sum_quantity,
            'assigned_at' => $this->assigned_at ? Carbon::parse($this->assigned_at)->toIso8601String() : null,
        ];
    }
}
