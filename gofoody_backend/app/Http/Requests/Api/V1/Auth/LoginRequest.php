<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

// POST /auth/login: login nhận email hoặc SĐT.
class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->login)) {
            $this->merge(['login' => mb_strtolower(trim($this->login))]);
        }
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
