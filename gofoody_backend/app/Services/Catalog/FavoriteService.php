<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

// Yêu thích. Danh sách vẫn trả SP đã ẩn (is_available=false), không trả SP đã xóa mềm.
class FavoriteService
{
    public function paginate(User $user): LengthAwarePaginator
    {
        return Product::select('products.*')
            ->forCard($user)
            ->join('favorites', 'favorites.product_id', '=', 'products.id')
            ->where('favorites.user_id', $user->id)
            ->orderByDesc('favorites.created_at')->orderByDesc('products.id')
            ->paginate(20);
    }

    // true = vừa thêm (201), false = đã có từ trước (200). insertOrIgnore chống trùng khi bấm 2 lần cùng lúc.
    public function add(User $user, int $productId): bool
    {
        Product::visible()->findOrFail($productId);

        return DB::table('favorites')->insertOrIgnore([
            'user_id' => $user->id,
            'product_id' => $productId,
            'created_at' => now(),
        ]) === 1;
    }

    public function remove(User $user, int $productId): void
    {
        $user->favoriteProducts()->detach($productId);
    }
}
