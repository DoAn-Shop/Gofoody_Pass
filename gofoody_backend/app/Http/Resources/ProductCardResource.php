<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// ProductCard. Cần query Product::forCard() để có stock, unit, category, ảnh đầu, is_favorite.
class ProductCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $onSale = $this->isOnSale();
        $stock = (int) $this->stock;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->localized('name'),
            'unit' => $this->unit?->localized('name'),
            'price' => $this->price,
            'sale_price' => $onSale ? $this->sale_price : null,
            'current_price' => $this->current_price,
            'is_on_sale' => $onSale,
            'image_url' => $this->images->first()?->url,
            'stock' => $stock,
            'in_stock' => $stock > 0,
            'avg_rating' => (float) $this->avg_rating,
            'is_favorite' => (bool) ($this->is_favorite ?? false),
            'is_available' => $this->isAvailable(),
        ];
    }
}
