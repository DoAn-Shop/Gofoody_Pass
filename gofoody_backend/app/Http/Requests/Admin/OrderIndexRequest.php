<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/orders: lọc đúng 1 trạng thái; giá trị sai → về danh sách kèm lỗi, không về trang trước.
// q = tên khách (tài khoản hoặc người nhận) hoặc mã đơn; khoảng trắng liên tiếp gộp thành một.
class OrderIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.orders.index';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('q'))) {
            $this->merge(['q' => trim(preg_replace('/\s+/u', ' ', $this->input('q')) ?? '')]);
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'status' => 'trạng thái', 'page' => 'trang'];
    }
}
