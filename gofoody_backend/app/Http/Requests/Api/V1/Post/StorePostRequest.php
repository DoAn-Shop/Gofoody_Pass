<?php

namespace App\Http\Requests\Api\V1\Post;

use App\Services\Media\CloudinaryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /posts (multipart). Không nhận status/user_id; product_id chỉ là liên kết, giá/tồn luôn đọc từ DB.
class StorePostRequest extends FormRequest
{
    public const MAX_IMAGES = 5;

    public const MAX_STEPS = 20;

    public const MAX_INGREDIENTS = 20;

    public function rules(): array
    {
        return [
            ...self::contentRules(),
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_IMAGES],
            'images.*' => self::imageRule(),
        ];
    }

    // Dùng chung cho tạo và sửa (sửa là thay toàn bộ nội dung).
    public static function contentRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'cook_minutes' => ['required', 'integer', 'between:1,1440'],
            'servings' => ['required', 'integer', 'between:1,50'],
            'steps' => ['required', 'array', 'min:1', 'max:'.self::MAX_STEPS],
            'steps.*' => ['required', 'string', 'max:1000'],
            'ingredients' => ['required', 'array', 'min:1', 'max:'.self::MAX_INGREDIENTS],
            'ingredients.*' => ['required', 'array:name,amount,product_id'],
            'ingredients.*.name' => ['required', 'string', 'max:100'],
            'ingredients.*.amount' => ['required', 'string', 'max:50'],
            // Nhiều nguyên liệu có thể trỏ cùng một SP; giỏ hàng sẽ gộp (cart_items distinct).
            'ingredients.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')->where('is_active', true)],
        ];
    }

    public static function imageRule(): array
    {
        return ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.CloudinaryService::MAX_MB * 1024];
    }
}
