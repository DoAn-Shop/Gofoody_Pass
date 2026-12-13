<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\CustomerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// POST /auth/register. Không có trường role: Service luôn gán customer.
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        // unique không lọc deleted_at: tài khoản xóa mềm vẫn giữ email/SĐT trong ràng buộc UK của CSDL.
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^0\d{9}$/', 'unique:users,phone'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'customer_type' => ['required', Rule::enum(CustomerType::class)],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
