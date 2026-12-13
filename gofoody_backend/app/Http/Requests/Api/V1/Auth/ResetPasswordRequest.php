<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Validation\Rules\Password;

// POST /auth/reset-password. Kế thừa chuẩn hóa email của ForgotPasswordRequest.
class ResetPasswordRequest extends ForgotPasswordRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }
}
