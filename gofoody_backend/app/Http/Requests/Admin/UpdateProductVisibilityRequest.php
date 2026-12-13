<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// PATCH /admin/products/{id}/visibility, /admin/categories/{id}/visibility: nhận trạng thái đích nên bấm lặp không đảo ngược kết quả.
class UpdateProductVisibilityRequest extends FormRequest
{
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
