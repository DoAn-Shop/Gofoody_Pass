<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Chi tiết SP = ProductCard + mô tả, danh mục, toàn bộ ảnh, HSD gần nhất, SP liên quan.
class ProductDetailResource extends ProductCardResource
{
    public function toArray(Request $request): array
    {
        $card = parent::toArray($request);

        return $card + [
            'description' => $this->localized('description'),
            'category' => ['id' => $this->category->id, 'name' => $this->category->localized('name')],
            'sale_end_at' => $card['is_on_sale'] ? $this->sale_end_at?->toIso8601String() : null,
            'images' => $this->images->map(fn ($i) => ['url' => $i->url, 'is_primary' => $i->is_primary])->values(),
            // withMin trả chuỗi thô từ DB, chuẩn hóa về Y-m-d
            'nearest_exp_date' => $this->nearest_exp_date ? Carbon::parse($this->nearest_exp_date)->toDateString() : null,
            'review_count' => (int) $this->review_count,
            // object: JsonResource sẽ array_values() mảng khóa số, làm mất khóa "5".."1".
            'rating_breakdown' => (object) $this->rating_breakdown,
            'related' => ProductCardResource::collection($this->related),
        ];
    }
}
