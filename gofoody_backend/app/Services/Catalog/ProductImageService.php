<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Media\CloudinaryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

// Ảnh sản phẩm. Mọi thao tác khóa dòng products để giữ: tối đa 5 ảnh, đúng 1 ảnh chính. SP xóa mềm giữ nguyên ảnh.
class ProductImageService
{
    public const MAX_IMAGES = 5;

    public function __construct(private CloudinaryService $cloudinary) {}

    public function add(Product $product, File $file): ProductImage
    {
        // Kiểm sớm để khỏi upload vô ích; kiểm lại trong transaction vì có thể có lượt thêm song song.
        $this->assertBelowLimit($product->images()->count());

        // Upload ngoài transaction để không giữ khóa CSDL trong lúc chờ mạng.
        $uploaded = $this->cloudinary->upload($file, 'products/'.$product->id);

        try {
            return DB::transaction(function () use ($product, $uploaded) {
                Product::withTrashed()->whereKey($product->id)->lockForUpdate()->first();
                $count = $product->images()->count();
                $this->assertBelowLimit($count);

                return $product->images()->create([
                    'url' => $uploaded['url'],
                    'public_id' => $uploaded['public_id'],
                    'is_primary' => $count === 0,
                    'sort_order' => $count === 0 ? 0 : $product->images()->max('sort_order') + 1,
                ]);
            });
        } catch (Throwable $e) {
            $this->cloudinary->discard($uploaded['public_id']);
            throw $e;
        }
    }

    // Chỉ gỡ liên kết, không gọi Cloudinary để URL snapshot của đơn luôn còn sống, kể cả đơn đặt đúng lúc đang gỡ.
    // shortcut: tệp không còn tham chiếu vẫn nằm trên Cloudinary và tốn dung lượng, cần dọn định kỳ khi dung lượng hoặc chi phí đáng kể.
    public function delete(ProductImage $image): void
    {
        DB::transaction(function () use ($image) {
            Product::withTrashed()->whereKey($image->product_id)->lockForUpdate()->first();
            $image = ProductImage::find($image->id);
            if (! $image) {
                return; // Lượt xóa khác đã xóa trước.
            }

            $image->delete();
            if ($image->is_primary) {
                ProductImage::where('product_id', $image->product_id)->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function setPrimary(ProductImage $image): ProductImage
    {
        return DB::transaction(function () use ($image) {
            Product::withTrashed()->whereKey($image->product_id)->lockForUpdate()->first();
            $image = ProductImage::findOrFail($image->id);
            ProductImage::where('product_id', $image->product_id)->whereKeyNot($image->id)->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);

            return $image;
        });
    }

    private function assertBelowLimit(int $count): void
    {
        if ($count >= self::MAX_IMAGES) {
            throw ValidationException::withMessages(['image' => __('api.image.limit', ['max' => self::MAX_IMAGES])]);
        }
    }
}
