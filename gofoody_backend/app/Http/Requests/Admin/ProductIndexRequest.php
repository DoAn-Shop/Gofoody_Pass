<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// GET /admin/products: giá trị lọc sai → về danh sách kèm lỗi, giống BatchIndexRequest.
class ProductIndexRequest extends FormRequest
{
    protected $redirectRoute = 'admin.products.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'hidden', 'deleted'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['q' => 'từ khóa', 'category_id' => 'danh mục', 'status' => 'trạng thái', 'page' => 'trang'];
    }
}
