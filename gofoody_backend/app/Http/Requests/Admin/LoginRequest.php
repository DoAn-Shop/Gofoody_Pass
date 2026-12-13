<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Api\V1\Auth\LoginRequest as ApiLoginRequest;

// POST /admin/login: như API (email hoặc SĐT, chữ thường) nhưng không có device_name.
class LoginRequest extends ApiLoginRequest
{
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ];
    }
}
