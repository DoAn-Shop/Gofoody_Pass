<?php

namespace App\Http\Resources;

use App\Services\Cart\CartService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Giỏ hàng. resource = Collection<CartItem> nạp product qua CartService::items().
// Dòng SP ngừng bán: line_total = 0, không tính vào subtotal. Có warning ở bất kỳ dòng nào → has_issue.
class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lines = $this->resource->map(function ($item) {
            $product = $item->product;
            $available = $product->isAvailable();
            $stock = (int) $product->stock;

            return [
                'id' => $item->id,
                'product' => new ProductCardResource($product),
                'quantity' => $item->quantity,
                'line_total' => $available ? $product->current_price * $item->quantity : 0,
                'is_available' => $available,
                'max_quantity' => $available ? min($stock, CartService::MAX_LINE_QUANTITY) : 0,
                'warning' => match (true) {
                    ! $available => __('api.cart.unavailable'),
                    $stock === 0 => __('api.cart.out_of_stock'),
                    $item->quantity > $stock => __('api.cart.only_left', ['count' => $stock]),
                    default => null,
                },
            ];
        });

        return [
            'items' => $lines->all(),
            'subtotal' => $lines->sum('line_total'),
            'item_count' => (int) $this->resource->sum('quantity'),
            'has_issue' => $lines->contains(fn ($line) => $line['warning'] !== null),
        ];
    }
}
