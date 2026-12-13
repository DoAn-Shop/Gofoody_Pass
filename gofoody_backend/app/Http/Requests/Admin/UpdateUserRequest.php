<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Sửa tài khoản nhân viên/shipper (route role:admin). Vai trò chỉ staff/shipper;
// đối tượng được sửa và điều kiện đổi vai trò do AdminUserService::update kiểm lại trong transaction.
class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => trim((string) $this->phone)]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^0\d{9}$/', Rule::unique('users', 'phone')->ignore((int) $this->route('user'))],
            'role' => ['required', Rule::in(['staff', 'shipper'])],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'họ tên', 'role' => 'vai trò'];
    }
}
