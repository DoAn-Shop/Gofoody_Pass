<?php

namespace App\Http\Requests\Api\V1\Order;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /orders. Field tiền app gửi kèm (subtotal, total…) không có trong rules → bị bỏ qua.
class PlaceOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            // Mã sai/hết hạn/hết lượt → 422 COUPON_INVALID từ OrderService (kiểm lại trong transaction), không tạo đơn.
            'coupon_code' => ['nullable', 'string', 'max:30'],
            'shipping_coupon_code' => ['nullable', 'string', 'max:30'], // ô mã phí giao
            'note' => ['nullable', 'string', 'max:500'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
