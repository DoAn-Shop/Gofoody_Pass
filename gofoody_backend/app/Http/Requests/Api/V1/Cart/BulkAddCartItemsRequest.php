<?php

namespace App\Http\Requests\Api\V1\Cart;

use App\Services\Cart\CartService;
use Illuminate\Foundation\Http\FormRequest;

// POST /cart/items/bulk. Không dùng exists: SP không có/ẩn → skipped "unavailable" để không tốn 1 query mỗi dòng.
class BulkAddCartItemsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ];
    }
}
