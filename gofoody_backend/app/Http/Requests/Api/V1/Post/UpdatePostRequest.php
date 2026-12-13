<?php

namespace App\Http\Requests\Api\V1\Post;

use Illuminate\Foundation\Http\FormRequest;

// PUT /posts/{id} (multipart gửi POST + _method=PUT). keep_image_ids: ảnh cũ giữ lại theo thứ tự; images: ảnh mới thêm sau.
// Tổng 1–5 ảnh được PostService kiểm sau khi khóa bài (cần biết ảnh hiện có).
class UpdatePostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...StorePostRequest::contentRules(),
            'keep_image_ids' => ['nullable', 'array', 'max:'.StorePostRequest::MAX_IMAGES],
            'keep_image_ids.*' => ['required', 'integer', 'distinct'],
            'images' => ['nullable', 'array', 'max:'.StorePostRequest::MAX_IMAGES],
            'images.*' => StorePostRequest::imageRule(),
        ];
    }
}
