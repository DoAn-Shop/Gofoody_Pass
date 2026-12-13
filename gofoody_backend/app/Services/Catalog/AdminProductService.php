<?php

namespace App\Services\Catalog;

use App\Exceptions\BusinessException;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Quản lý sản phẩm trên web quản trị. Ẩn = is_active false; xóa = xóa mềm; không có xóa cứng.
class AdminProductService
{
    // Danh sách mới nhất trước. Mặc định không gồm SP đã xóa; $filters đã qua Form Request.
    public function paginate(array $filters): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;
        $keyword = trim((string) ($filters['q'] ?? ''));

        return Product::query()
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'hidden', fn ($q) => $q->where('is_active', false))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w
                ->matchingKeyword(Str::lower(Str::ascii($keyword)))
                ->orWhere('products.sku', 'like', '%'.addcslashes($keyword, '%_\\').'%')))
            ->withStock()
            ->with([
                'category' => fn ($q) => $q->withTrashed(),
                'unit',
                'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id'),
            ])
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();
    }

    public function detail(int $id): Product
    {
        return Product::withTrashed()->withStock()->with([
            'category' => fn ($q) => $q->withTrashed(),
            'unit',
            'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id'),
        ])->findOrFail($id);
    }

    // SP mới luôn ẩn để thêm ảnh và nhập lô trước khi mở bán. Slug sinh một lần, sửa tên không đổi slug.
    public function create(array $data): Product
    {
        return $this->guardSku($data['sku'], fn () => DB::transaction(function () use ($data) {
            $this->assertCategoryAssignable($data['category_id']);

            return Product::create([
                ...$this->normalize($data),
                'slug' => $this->uniqueSlug($data['name_vi']),
                'is_active' => false,
            ]);
        }));
    }

    public function update(int $id, array $data): Product
    {
        return $this->guardSku($data['sku'], fn () => DB::transaction(function () use ($id, $data) {
            // Cùng khóa dòng SP với InventoryService::importBatch nên không lọt lô mới giữa lúc kiểm unit_id.
            $product = Product::lockForUpdate()->findOrFail($id);
            if ((int) $data['unit_id'] !== $product->unit_id && $this->hasBatches($product)) {
                throw ValidationException::withMessages(['unit_id' => __('api.product.unit_locked')]);
            }
            // Giữ nguyên danh mục đã xóa mềm thì vẫn sửa được SP; chỉ chặn khi chuyển sang danh mục khác.
            if ((int) $data['category_id'] !== $product->category_id) {
                $this->assertCategoryAssignable($data['category_id']);
            }
            $product->update($this->normalize($data));

            return $product;
        }));
    }

    public function setVisibility(int $id, bool $visible): Product
    {
        return DB::transaction(function () use ($id, $visible) {
            $product = Product::lockForUpdate()->findOrFail($id);
            $product->update(['is_active' => $visible]);

            return $product;
        });
    }

    // Chặn khi còn hàng vật lý hoặc hàng đang giữ ở bất kỳ lô nào, kể cả lô khóa/hết hạn. Không tự đổi tồn, xóa lô hay giải phóng giữ hàng.
    public function delete(int $id): Product
    {
        return DB::transaction(function () use ($id) {
            $product = Product::lockForUpdate()->findOrFail($id);
            $batches = Batch::where('product_id', $id)->lockForUpdate()->get(['quantity_available', 'quantity_reserved']);
            if ($batches->sum('quantity_available') + $batches->sum('quantity_reserved') > 0) {
                throw new BusinessException('PRODUCT_HAS_STOCK', 409);
            }
            $product->delete();

            return $product;
        });
    }

    // Khôi phục luôn về trạng thái ẩn; SKU và slug không đổi vì ràng buộc unique đã tính cả SP xóa mềm.
    public function restore(int $id): Product
    {
        return DB::transaction(function () use ($id) {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $product->trashed()) {
                throw new BusinessException('INVALID_TRANSITION', 409);
            }
            if (! $this->lockLiveCategory($product->category_id)) {
                throw new BusinessException('PRODUCT_CATEGORY_DELETED', 409);
            }
            $product->is_active = false;
            $product->restore();

            return $product;
        });
    }

    public function hasBatches(Product $product): bool
    {
        return $product->batches()->exists();
    }

    // Tồn vật lý theo schema batches: quantity_available (trong kho, chưa giữ) + quantity_reserved (đang giữ cho đơn), mọi trạng thái lô.
    public function physicalStock(Product $product): Collection
    {
        $batches = $product->batches()->get(['quantity_available', 'quantity_reserved']);

        return collect(['available' => (int) $batches->sum('quantity_available'), 'reserved' => (int) $batches->sum('quantity_reserved')]);
    }

    // Form Request kiểm danh mục ngoài transaction; kiểm lại trong khóa để không lọt SP vào danh mục vừa bị xóa mềm.
    private function assertCategoryAssignable(int|string $categoryId): void
    {
        if (! $this->lockLiveCategory($categoryId)) {
            throw ValidationException::withMessages(['category_id' => __('api.product.category_deleted')]);
        }
    }

    // Thứ tự khóa luôn là products → categories; AdminCategoryService::delete chỉ khóa categories nên không tạo vòng deadlock.
    private function lockLiveCategory(int|string $categoryId): bool
    {
        return Category::whereKey($categoryId)->lockForUpdate()->first(['id']) !== null;
    }

    private function normalize(array $data): array
    {
        // Bỏ giá KM thì bỏ luôn ngày KM để không còn lịch trơ.
        if (($data['sale_price'] ?? null) === null) {
            $data['sale_start_at'] = $data['sale_end_at'] = null;
        }
        // Tag lưu dạng slug vì Product::matchingKeyword tìm theo slug.
        $tags = collect(explode(',', (string) ($data['tags'] ?? '')))->map(fn ($tag) => Str::slug($tag))->filter()->unique()->implode(',');
        $data['tags'] = $tags === '' ? null : $tags;

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 210, '') ?: 'san-pham';
        $slug = $base;
        for ($n = 2; Product::withTrashed()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    // Hai lượt lưu cùng SKU song song cùng qua validation: lỗi unique của CSDL được trả về như lỗi nhập liệu.
    private function guardSku(string $sku, callable $save): Product
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $e) {
            if (Product::withTrashed()->where('sku', $sku)->exists()) {
                throw ValidationException::withMessages(['sku' => __('validation.unique', ['attribute' => 'SKU'])]);
            }
            throw $e;
        }
    }
}
