<?php

namespace App\Http\Resources;

use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// $quote = ShippingFeeService::quote() không có subtotal: phí ước tính chưa áp miễn phí giao hàng.
// in_range có thể false nếu admin thu hẹp bán kính sau khi khách đã lưu địa chỉ.
class AddressResource extends JsonResource
{
    public function __construct(Address $address, private readonly array $quote)
    {
        parent::__construct($address);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receiver_name' => $this->receiver_name,
            'receiver_phone' => $this->receiver_phone,
            'address_line' => $this->address_line,
            'ward' => $this->ward,
            'district' => $this->district,
            'city' => $this->city,
            'formatted_address' => $this->formatted_address,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'note' => $this->note,
            'is_default' => $this->is_default,
            'distance_km' => $this->quote['distance_km'],
            'shipping_fee_estimate' => $this->quote['shipping_fee'],
            'in_range' => $this->quote['in_range'],
        ];
    }
}
