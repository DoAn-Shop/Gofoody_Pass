<?php

namespace App\Http\Requests\Api\V1\Order;

use Illuminate\Foundation\Http\FormRequest;

// POST /orders/{id}/cancel. Middleware TrimStrings biến chuỗi toàn khoảng trắng thành null → required báo 422.
class CancelOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    // Khóa chung 'reason' còn dùng cho báo cáo đánh giá nên tên riêng nằm ở 'cancel_reason'.
    public function attributes(): array
    {
        return ['reason' => __('validation.attributes.cancel_reason')];
    }
}
