<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductIndexRequest;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Http\Requests\Admin\UpdateProductVisibilityRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\Catalog\AdminProductService;
use App\Services\Catalog\ProductImageService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

// Sản phẩm trên web quản trị. Staff chỉ xem; route còn lại gắn role:admin.
class ProductController extends Controller
{
    public function __construct(private readonly AdminProductService $products) {}

    public function index(ProductIndexRequest $request): View
    {
        $filters = $request->validated();

        return view('admin.products.index', [
            'products' => $this->products->paginate($filters),
            'filters' => $filters,
            'categories' => Category::withTrashed()->orderBy('name_vi')->get(['id', 'name_vi', 'deleted_at']),
        ]);
    }

    public function show(int $product): View
    {
        $model = $this->products->detail($product);

        return view('admin.products.show', ['product' => $model, 'physical' => $this->products->physicalStock($model)]);
    }

    public function create(): View
    {
        return view('admin.products.create', $this->formOptions());
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = $this->products->create($request->validated());

        return redirect()->route('admin.products.edit', $product->id)->with('status', __('api.product.created', ['sku' => $product->sku]));
    }

    public function edit(int $product): View
    {
        $model = Product::with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')])->findOrFail($product);

        return view('admin.products.edit', [
            'product' => $model,
            'unitLocked' => $this->products->hasBatches($model),
            'maxImages' => ProductImageService::MAX_IMAGES,
            ...$this->formOptions($model),
        ]);
    }

    public function update(SaveProductRequest $request, int $product): RedirectResponse
    {
        $updated = $this->products->update($product, $request->validated());

        return redirect()->route('admin.products.show', $updated->id)->with('status', __('api.product.updated', ['sku' => $updated->sku]));
    }

    public function visibility(UpdateProductVisibilityRequest $request, int $product): RedirectResponse
    {
        $updated = $this->products->setVisibility($product, $request->boolean('is_active'));

        return back()->with('status', __($updated->is_active ? 'api.product.shown' : 'api.product.hidden', ['sku' => $updated->sku]));
    }

    public function destroy(int $product): RedirectResponse
    {
        try {
            $deleted = $this->products->delete($product);
        } catch (BusinessException $e) {
            return back()->withErrors(['product' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.products.show', $deleted->id)->with('status', __('api.product.deleted', ['sku' => $deleted->sku]));
    }

    public function restore(int $product): RedirectResponse
    {
        try {
            $restored = $this->products->restore($product);
        } catch (BusinessException $e) {
            return back()->withErrors(['product' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.product.restored', ['sku' => $restored->sku]));
    }

    private function formOptions(?Product $product = null): array
    {
        return [
            // Danh mục đã xóa mềm chỉ hiện khi SP đang thuộc nó.
            'categories' => Category::withTrashed()
                ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $product?->category_id))
                ->orderBy('name_vi')->get(['id', 'name_vi', 'is_active', 'deleted_at']),
            'units' => Unit::orderBy('name_vi')->get(['id', 'name_vi']),
        ];
    }
}
