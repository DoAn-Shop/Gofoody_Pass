<?php

namespace App\Services\Catalog;

use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Services\Media\CloudinaryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

// Quản lý danh mục trên web quản trị. Ẩn = is_active false, không đổi is_active của SP; xóa = xóa mềm; không có xóa cứng.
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
            return Category::create([...$data, 'slug' => $this->uniqueSlug($data['name_vi']), 'is_active' => false]);
        } catch (UniqueConstraintViolationException) {
            // Hai lượt tạo cùng tên song song cùng thấy slug còn trống.
            throw ValidationException::withMessages(['name_vi' => __('api.category.slug_conflict')]);
        }
    }

    public function update(int $id, array $data): Category
    {
        return DB::transaction(function () use ($id, $data) {
            $category = Category::lockForUpdate()->findOrFail($id);
            $category->update($data);

            return $category;
        });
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
    // shortcut: tệp cũ không còn tham chiếu vẫn nằm trên Cloudinary và tốn dung lượng, cần dọn định kỳ khi dung lượng hoặc chi phí đáng kể.
    public function setImage(int $id, File $file): Category
    {
        $uploaded = $this->cloudinary->upload($file, 'categories/'.$id);

        try {
            return DB::transaction(function () use ($id, $uploaded) {
                $category = Category::lockForUpdate()->findOrFail($id);
                $category->update(['image_url' => $uploaded['url'], 'image_public_id' => $uploaded['public_id']]);

                return $category;
            });
        } catch (Throwable $e) {
            $this->cloudinary->discard($uploaded['public_id']);
            throw $e;
        }
    }

    // Chỉ gỡ liên kết, không gọi Cloudinary (nhất quán với ảnh sản phẩm).
    public function removeImage(int $id): Category
    {
        return DB::transaction(function () use ($id) {
            $category = Category::lockForUpdate()->findOrFail($id);
            $category->update(['image_url' => null, 'image_public_id' => null]);

            return $category;
        });
    }

    // Cột slug tối đa 120: chừa chỗ cho hậu tố -n.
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
