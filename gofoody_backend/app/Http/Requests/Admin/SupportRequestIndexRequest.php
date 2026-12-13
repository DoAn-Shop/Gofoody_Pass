<?php

namespace App\Http\Requests\Admin;

use App\Enums\SupportRequestStatus;
use App\Enums\SupportRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/support-requests: giá trị lọc sai → về danh sách kèm lỗi, cùng cách với đơn hàng.
class SupportRequestIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.support-requests.index';

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(SupportRequestStatus::class)],
            'type' => ['nullable', Rule::enum(SupportRequestType::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['status' => 'trạng thái', 'type' => 'loại yêu cầu', 'q' => 'từ khóa', 'page' => 'trang'];
    }
}
