<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/coupons: giá trị lọc sai → về danh sách kèm lỗi, giống CategoryIndexRequest.
class CouponIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.coupons.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(['running', 'upcoming', 'expired', 'inactive'])],
            'program' => ['nullable', Rule::in(['general', 'vip', 'minigame'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'state' => 'trạng thái', 'program' => 'chương trình', 'page' => 'trang'];
    }
}
