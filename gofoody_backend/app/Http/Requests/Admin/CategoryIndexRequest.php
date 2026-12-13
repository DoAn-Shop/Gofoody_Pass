<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/categories: giá trị lọc sai → về danh sách kèm lỗi, giống ProductIndexRequest.
class CategoryIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.categories.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'hidden', 'deleted'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'status' => 'trạng thái', 'page' => 'trang'];
    }
}
