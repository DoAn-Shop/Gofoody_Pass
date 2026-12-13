<?php

namespace App\Http\Requests\Api\V1\Shipping;

use Illuminate\Foundation\Http\FormRequest;

// POST /shipping/quote. Không có subtotal → không áp miễn phí giao hàng.
class ShippingQuoteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'subtotal' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ];
    }
}
