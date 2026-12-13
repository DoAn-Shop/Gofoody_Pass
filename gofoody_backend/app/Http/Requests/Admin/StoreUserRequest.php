<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// POST /admin/users: chỉ tạo staff/shipper; không nhận status. Quy tắc email/SĐT/mật khẩu giống RegisterRequest.
class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        // unique không lọc deleted_at: tài khoản xóa mềm vẫn giữ email/SĐT trong UK của CSDL.
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^0\d{9}$/', 'unique:users,phone'],
            // Tick "Gửi lời mời qua email" thì bỏ hẳn mật khẩu (người được mời tự đặt); email trùng khách hàng bị chặn bởi unique ở trên.
            'invite' => ['sometimes', 'boolean'],
            'password' => ['exclude_if:invite,1,true', 'required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'role' => ['required', Rule::in(['staff', 'shipper'])],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'họ tên', 'role' => 'vai trò'];
    }
}
