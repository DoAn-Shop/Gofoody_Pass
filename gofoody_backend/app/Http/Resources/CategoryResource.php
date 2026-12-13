<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// GET /categories. product_count = số SP đang hiển thị, không xét tồn kho.
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->localized('name'),
            'image_url' => $this->image_url,
            'product_count' => (int) $this->products_count,
        ];
    }
}
