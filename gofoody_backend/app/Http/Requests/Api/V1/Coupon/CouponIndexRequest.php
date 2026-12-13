<?php

namespace App\Http\Requests\Api\V1\Coupon;

use Illuminate\Foundation\Http\FormRequest;

// GET /coupons: 20 mã/trang cố định ở server, client chỉ gửi page; không nhận subtotal.
class CouponIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // max: chặn page cực lớn làm offset (page-1)*20 tràn số → 500; 10000 trang = 200k mã, dư xa thực tế.
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
