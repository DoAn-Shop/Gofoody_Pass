<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

// POST /auth/google: password chỉ gửi khi server trả GOOGLE_LINK_REQUIRED (liên kết lần đầu).
class GoogleLoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id_token' => ['required', 'string', 'max:4096'],
            'password' => ['nullable', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
