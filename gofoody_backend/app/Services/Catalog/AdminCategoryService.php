<?php

namespace App\Services\Catalog;

use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Services\Media\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminCategoryService
{
    public function __construct(private CloudinaryService $cloudinary) {}

    // Theo thứ tự hiển thị trên app. Mặc định không gồm danh mục đã xóa; $filters đã qua Form Request.
    public function paginate(array $filters): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;
        $keyword = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return Category::query()
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'hidden', fn ($q) => $q->where('is_active', false))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_vi', 'like', $like)->orWhere('name_en', 'like', $like)))
            ->withCount(['products', 'products as active_products_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(20)->withQueryString();
    }

    // Danh mục mới luôn ẩn để thêm ảnh và sản phẩm trước khi hiện. Slug sinh một lần, sửa tên không đổi slug.
    public function create(array $data): Category
    {
        try {
            return Category::create([...Arr::except($data, ['image', 'remove_image']), 'slug' => $this->uniqueSlug($data['name_vi']), 'is_active' => false]);
        } catch (UniqueConstraintViolationException) {
            // Hai lượt tạo cùng tên song song cùng thấy slug còn trống.
            throw ValidationException::withMessages(['name_vi' => __('api.category.slug_conflict')]);
        }
    }

    public function update(int $id, array $data): Category
    {
        $file = $data['image'] ?? null;
        $image = empty($data['remove_image']) ? [] : ['image_url' => null, 'image_public_id' => null];
        if ($file) {
            Category::findOrFail($id); // danh mục đã xóa không tốn một lượt upload
            $uploaded = $this->cloudinary->upload($file, 'categories/'.$id);
            $image = ['image_url' => $uploaded['url'], 'image_public_id' => $uploaded['public_id']];
        }

        try {
            return DB::transaction(function () use ($id, $data, $image) {
                $category = Category::lockForUpdate()->findOrFail($id);
                $category->update([...Arr::except($data, ['image', 'remove_image']), ...$image]);

                return $category;
            });
        } catch (Throwable $e) {
            if ($file) {
                $this->cloudinary->discard($uploaded['public_id']);
            }
            throw $e;
        }
    }

    public function setVisibility(int $id, bool $visible): Category
    {
        return DB::transaction(function () use ($id, $visible) {
            $category = Category::lockForUpdate()->findOrFail($id);
            $category->update(['is_active' => $visible]);

            return $category;
        });
    }

    // Chặn khi còn SP chưa xóa, kể cả SP đang ẩn. Cùng khóa dòng danh mục với AdminProductService nên không lọt SP mới vào.
    public function delete(int $id): Category
    {
        return DB::transaction(function () use ($id) {
            $category = Category::lockForUpdate()->findOrFail($id);
            if ($category->products()->exists()) {
                throw new BusinessException('CATEGORY_HAS_PRODUCTS', 409);
            }
            $category->delete();

            return $category;
        });
    }

    // Khôi phục luôn về trạng thái ẩn; slug không đổi vì ràng buộc unique đã tính cả danh mục xóa mềm.
    public function restore(int $id): Category
    {
        return DB::transaction(function () use ($id) {
            $category = Category::withTrashed()->lockForUpdate()->findOrFail($id);
            if (! $category->trashed()) {
                throw new BusinessException('INVALID_TRANSITION', 409);
            }
            $category->is_active = false;
            $category->restore();

            return $category;
        });
    }

    // Upload ngoài transaction để không giữ khóa CSDL trong lúc chờ mạng; upload lỗi thì chưa đụng ảnh cũ.
    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 110, '') ?: 'danh-muc';
        $slug = $base;
        for ($n = 2; Category::withTrashed()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}
