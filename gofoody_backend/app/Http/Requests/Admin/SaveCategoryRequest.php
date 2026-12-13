<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// Thêm/sửa danh mục. slug, is_active, ảnh không nhận từ form này. Giới hạn theo cột categories.
class SaveCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name_vi' => ['required', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    public function attributes(): array
    {
        return ['name_vi' => 'tên tiếng Việt', 'name_en' => 'tên tiếng Anh', 'sort_order' => 'thứ tự hiển thị'];
    }
}
