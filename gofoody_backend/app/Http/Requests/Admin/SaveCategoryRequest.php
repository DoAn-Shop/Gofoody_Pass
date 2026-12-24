<?php

namespace App\Http\Requests\Admin;

use App\Services\Media\CloudinaryService;
use Illuminate\Foundation\Http\FormRequest;

class SaveCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name_vi' => ['required', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.CloudinaryService::MAX_MB * 1024],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name_vi' => 'tên tiếng Việt', 'name_en' => 'tên tiếng Anh', 'sort_order' => 'thứ tự hiển thị', 'image' => 'ảnh'];
    }
}
