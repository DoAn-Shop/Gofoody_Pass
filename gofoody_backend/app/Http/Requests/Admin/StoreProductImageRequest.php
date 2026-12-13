<?php

namespace App\Http\Requests\Admin;

use App\Services\Media\CloudinaryService;
use Illuminate\Foundation\Http\FormRequest;

// POST /admin/products/{id}/images, /admin/categories/{id}/image. Kiểm sớm để file sai không bị gửi lên Cloudinary; CloudinaryService kiểm lại MIME thật.
class StoreProductImageRequest extends FormRequest
{
    public function rules(): array
    {
        return ['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.CloudinaryService::MAX_MB * 1024]];
    }

    public function attributes(): array
    {
        return ['image' => 'ảnh'];
    }
}
