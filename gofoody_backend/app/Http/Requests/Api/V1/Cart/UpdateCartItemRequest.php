<?php

namespace App\Http\Requests\Api\V1\Cart;

use App\Services\Cart\CartService;
use Illuminate\Foundation\Http\FormRequest;

// PUT /cart/items/{id}: đặt số lượng tuyệt đối.
class UpdateCartItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ];
    }
}
