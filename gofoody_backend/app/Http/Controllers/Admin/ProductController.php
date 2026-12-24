<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Admin\Concerns\RunsBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkSelectionRequest;
use App\Http\Requests\Admin\ProductIndexRequest;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Http\Requests\Admin\UpdateProductVisibilityRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\Catalog\AdminProductService;
use App\Support\AdminList;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductController extends Controller
{
    use RunsBulkAction;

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
        $edit = redirect()->route('admin.products.edit', $product->id);
        try {
            $this->products->addImages($product->id, $request->validated());
        } catch (Throwable $e) {

            report($e);
            $reason = $e instanceof BusinessException || $e instanceof ValidationException ? $e->getMessage() : __('api.errors.SERVER_ERROR');

            return $edit->withErrors(['images' => __('api.product.created_without_images', ['sku' => $product->sku, 'reason' => $reason])]);
        }

        return $edit->with('status', __('api.product.created', ['sku' => $product->sku]));
    }

    public function edit(int $product): View
    {
        $model = Product::with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')])->findOrFail($product);

        return view('admin.products.edit', [
            'product' => $model,
            'unitLocked' => $this->products->hasBatches($model),
            ...$this->formOptions($model),
        ]);
    }

    public function update(SaveProductRequest $request, int $product): RedirectResponse
    {
        try {
            $updated = $this->products->update($product, $request->validated());
        } catch (BusinessException $e) {
            // Cloudinary lỗi (503): chưa lưu gì, giữ chữ đã gõ để thử lại.
            return back()->withInput()->withErrors(['images' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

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

        return AdminList::redirect('admin.products.index')->with('status', __('api.product.deleted', ['sku' => $deleted->sku]));
    }

    public function bulkDestroy(BulkSelectionRequest $request): RedirectResponse
    {
        $ids = array_values(array_unique(array_map(intval(...), $request->validated('ids'))));

        return $this->runBulk('admin.products.index', $ids, Product::withTrashed()->whereKey($ids)->pluck('sku', 'id'),
            fn (int $id) => $this->products->delete($id), 'api.product.bulk_deleted');
    }

    public function bulkHide(BulkSelectionRequest $request): RedirectResponse
    {
        $ids = array_values(array_unique(array_map(intval(...), $request->validated('ids'))));

        return $this->runBulk('admin.products.index', $ids, Product::withTrashed()->whereKey($ids)->pluck('sku', 'id'), function (int $id) {
            if (! $this->products->setVisibility($id, false)->wasChanged('is_active')) {
                throw new BusinessException('PRODUCT_ALREADY_HIDDEN', 409, __('api.product.already_hidden'));
            }
        }, 'api.product.bulk_hidden', 'PRODUCT_ALREADY_HIDDEN')->with('bulk_kept_label', 'được bỏ qua');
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
