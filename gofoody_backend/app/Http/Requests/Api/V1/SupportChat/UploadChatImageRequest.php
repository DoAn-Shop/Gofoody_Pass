<?php

namespace App\Http\Requests\Api\V1\SupportChat;

use App\Services\Support\ChatImageService;
use Illuminate\Foundation\Http\FormRequest;

// POST /api/v1/support-chat/images (khách) và POST /admin/chat/images (nhân viên, thêm room_id).
// Kiểm sớm để file sai không lên Cloudinary; MIME thật kiểm lại trong CloudinaryService.
class UploadChatImageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.ChatImageService::MAX_MB * 1024],
        ] + ($this->routeIs('admin.*') ? ['room_id' => ['required', 'string', 'max:30']] : []);
    }
}
