<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductImageRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalog\ProductImageService;
use Illuminate\Http\RedirectResponse;

// Ảnh sản phẩm trên web quản trị, chỉ admin. SP đã xóa mềm giữ nguyên ảnh và không cho thao tác (404).
class ProductImageController extends Controller
{
    public function __construct(private readonly ProductImageService $images) {}

    public function store(StoreProductImageRequest $request, int $product): RedirectResponse
    {
        $model = Product::findOrFail($product);

        return $this->attempt(function () use ($model, $request) {
            $this->images->add($model, $request->file('image'));

            return __('api.product.image_added');
        });
    }

    public function destroy(int $image): RedirectResponse
    {
        $this->images->delete($this->visibleImage($image));

        return back()->with('status', __('api.product.image_unlinked'));
    }

    public function primary(int $image): RedirectResponse
    {
        $model = $this->visibleImage($image);

        return $this->attempt(function () use ($model) {
            $this->images->setPrimary($model);

            return __('api.product.image_primary');
        });
    }

    private function visibleImage(int $id): ProductImage
    {
        return ProductImage::whereHas('product')->findOrFail($id);
    }

    // Cloudinary lỗi (503) → báo ngay trên trang, dữ liệu ảnh giữ nguyên để thử lại.
    private function attempt(callable $action): RedirectResponse
    {
        try {
            return back()->with('status', $action());
        } catch (BusinessException $e) {
            return back()->withErrors(['image' => $e->getMessage()])->with('error_code', $e->errorCode);
        }
    }
}
