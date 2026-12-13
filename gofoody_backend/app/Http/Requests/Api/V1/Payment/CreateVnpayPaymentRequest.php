<?php

namespace App\Http\Requests\Api\V1\Payment;

use Illuminate\Foundation\Http\FormRequest;

// POST /payments/vnpay/create. Số tiền không nhận từ app, lấy từ orders.total.
class CreateVnpayPaymentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
