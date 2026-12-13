<?php

namespace App\Http\Requests\Api\V1\Me;

use App\Services\Account\AccountService;
use Illuminate\Foundation\Http\FormRequest;

// POST /me/avatar, customer + shipper. Kiểm sớm để file sai không bị gửi lên Cloudinary.
class UpdateAvatarRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.AccountService::AVATAR_MAX_MB * 1024],
        ];
    }
}
