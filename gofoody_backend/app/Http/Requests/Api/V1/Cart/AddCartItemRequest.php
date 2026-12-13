<?php

namespace App\Http\Requests\Api\V1\Cart;

use App\Services\Cart\CartService;
use Illuminate\Foundation\Http\FormRequest;

// POST /cart/items. SP không tồn tại → 422; SP ẩn/xóa mềm → 409 ở CartService.
class AddCartItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ];
    }
}
