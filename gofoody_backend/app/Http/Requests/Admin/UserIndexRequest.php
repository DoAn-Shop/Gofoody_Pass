<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/users: giá trị lọc sai → về danh sách kèm lỗi, giống CategoryIndexRequest.
class UserIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.users.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'role' => 'vai trò', 'status' => 'trạng thái', 'page' => 'trang'];
    }
}
