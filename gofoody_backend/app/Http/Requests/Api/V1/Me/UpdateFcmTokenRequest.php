<?php

namespace App\Http\Requests\Api\V1\Me;

use Illuminate\Foundation\Http\FormRequest;

// PUT /me/fcm-token, chỉ customer. Cột users.fcm_token là varchar(255).
class UpdateFcmTokenRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fcm_token' => ['required', 'string', 'max:255'],
            // PUT + DELETE: thứ tự theo bản cài. Thiếu installation_id = app cũ, giữ hành vi cũ.
            'installation_id' => ['nullable', 'uuid'],
            'seq' => ['required_with:installation_id', 'nullable', 'integer', 'min:1', 'max:9007199254740991'],
            // Bí mật bản cài (64 hex) – quyền đổi thứ tự/gắn token của đúng bản cài đó.
            'installation_secret' => ['required_with:installation_id', 'nullable', 'string', 'regex:/^[0-9a-f]{64}$/'],
        ];
    }
}
