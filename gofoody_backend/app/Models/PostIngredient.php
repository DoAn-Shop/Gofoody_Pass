<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// product_id tùy chọn: chỉ là liên kết gợi ý mua, không quy đổi amount ra số lượng.
#[Fillable(['name', 'amount', 'product_id', 'sort_order'])]
class PostIngredient extends Model
{
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
