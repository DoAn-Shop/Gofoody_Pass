<?php

namespace App\Http\Requests\Api\V1\Order;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /orders/preview. Preview nhận cả vnpay; coupon chưa hỗ trợ → coupon.valid=false.
class PreviewOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'coupon_code' => ['nullable', 'string', 'max:30'],
            'shipping_coupon_code' => ['nullable', 'string', 'max:30'], // ô mã phí giao
        ];
    }
}
