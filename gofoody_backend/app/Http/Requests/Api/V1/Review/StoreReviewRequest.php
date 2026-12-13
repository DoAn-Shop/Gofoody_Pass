<?php

namespace App\Http\Requests\Api\V1\Review;

use Illuminate\Foundation\Http\FormRequest;

// POST /reviews. Quyền với order_item kiểm ở ReviewService, không tin dữ liệu khác do app gửi.
class StoreReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer', 'min:1', 'max:999999999999999999'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
