<?php

namespace App\Services\Cart;

use App\Exceptions\BusinessException;
use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Giỏ hàng. Không giữ hàng: chỉ chặn vượt tồn còn bán (Batch::sellable qua withStock),
// giữ thật khi đặt đơn. Không lưu giá: line_total/subtotal tính từ giá hiện hành mỗi lần đọc.
class CartService
{
    public const MAX_LINE_QUANTITY = 99;

    // Chỉ đọc: chưa có giỏ thì trả rỗng, không tạo dòng carts. Nạp cả SP đã xóa mềm để báo "ngừng bán".
    public function items(User $user): Collection
    {
        $cart = Cart::where('user_id', $user->id)->first();

        return $cart
            ? $cart->items()->with(['product' => fn ($q) => $q->withTrashed()->forCard($user)])->orderBy('id')->get()
            : new Collection;
    }

    // Cộng dồn nếu SP đã có trong giỏ.
    public function add(User $user, int $productId, int $quantity): void
    {
        DB::transaction(function () use ($user, $productId, $quantity) {
            $cart = $this->lockCart($user);
            $product = $this->availableProduct($productId);
            $item = $cart->items()->firstOrNew(['product_id' => $productId]);
            $total = (int) $item->quantity + $quantity;

            if ($total > self::MAX_LINE_QUANTITY) {
                throw ValidationException::withMessages(['quantity' => __('api.cart.line_limit', ['max' => self::MAX_LINE_QUANTITY])]);
            }
            $this->ensureStock($product, $total);

            $item->quantity = $total;
            $item->save();
        });
    }

    // Đặt số lượng tuyệt đối (1..99 đã kiểm ở Form Request).
    public function update(User $user, int $itemId, int $quantity): void
    {
        DB::transaction(function () use ($user, $itemId, $quantity) {
            $item = $this->lockCart($user)->items()->findOrFail($itemId);
            $this->ensureStock($this->availableProduct($item->product_id), $quantity);
            $item->update(['quantity' => $quantity]);
        });
    }

    // Luôn xóa được, kể cả dòng có SP đã ẩn. Dòng của người khác → 404. Khóa giỏ để không chen giữa add/update.
    public function remove(User $user, int $itemId): void
    {
        DB::transaction(fn () => $this->lockCart($user)->items()->findOrFail($itemId)->delete());
    }

    // "Thêm tất cả": dòng không thêm được vào skipped kèm lý do, không làm hỏng cả request.
    // $lines = [['product_id' => int, 'quantity' => int], ...], product_id không trùng (Form Request kiểm).
    public function addMany(User $user, array $lines): array
    {
        return DB::transaction(function () use ($user, $lines) {
            $cart = $this->lockCart($user);
            $ids = array_map(fn ($l) => (int) $l['product_id'], $lines);
            $products = Product::visible()->withStock()->whereIn('id', $ids)->get()->keyBy('id');
            $existing = $cart->items()->whereIn('product_id', $ids)->get()->keyBy('product_id');

            $added = $skipped = [];
            foreach ($lines as $line) {
                $id = (int) $line['product_id'];
                $quantity = (int) $line['quantity'];
                $product = $products->get($id);
                $inCart = (int) $existing->get($id)?->quantity; // chưa có dòng → 0
                $total = $inCart + $quantity;

                if (! $product) {
                    $skipped[] = ['product_id' => $id, 'reason' => 'unavailable'];
                } elseif ($total > self::MAX_LINE_QUANTITY) {
                    $skipped[] = ['product_id' => $id, 'reason' => 'line_limit'];
                } elseif ($total > (int) $product->stock) {
                    $skipped[] = ['product_id' => $id, 'reason' => 'out_of_stock', 'available' => (int) $product->stock];
                } else {
                    $cart->items()->updateOrCreate(['product_id' => $id], ['quantity' => $total]);
                    $added[] = ['product_id' => $id, 'quantity' => $quantity];
                }
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }

    private function lockCart(User $user): Cart
    {
        // firstOrCreate rơi về createOrFirst khi trùng UK user_id → hai request đầu tiên song song không lỗi 500.
        Cart::firstOrCreate(['user_id' => $user->id]);

        // Khóa dòng giỏ: các thao tác của cùng một user chạy lần lượt, cộng dồn không mất lượt.
        return Cart::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
    }

    // SP ẩn, thuộc danh mục ẩn hoặc đã xóa mềm → 409 PRODUCT_UNAVAILABLE (SP không tồn tại đã bị Form Request chặn 422).
    private function availableProduct(int $productId): Product
    {
        return Product::visible()->withStock()->find($productId)
            ?? throw new BusinessException('PRODUCT_UNAVAILABLE', 409);
    }

    // Cùng định dạng errors.items với đặt đơn.
    private function ensureStock(Product $product, int $requested): void
    {
        $available = (int) $product->stock;
        if ($requested > $available) {
            throw new BusinessException('OUT_OF_STOCK', 409, errors: ['items' => [[
                'product_id' => $product->id,
                'name' => $product->localized('name'),
                'requested' => $requested,
                'available' => $available,
            ]]]);
        }
    }
}
