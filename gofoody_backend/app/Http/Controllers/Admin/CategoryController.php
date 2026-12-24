<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryIndexRequest;
use App\Http\Requests\Admin\SaveCategoryRequest;
use App\Http\Requests\Admin\UpdateProductVisibilityRequest;
use App\Models\Category;
use App\Services\Catalog\AdminCategoryService;
use App\Support\AdminList;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CategoryController extends Controller
{
    public function __construct(private readonly AdminCategoryService $categories) {}

    public function index(CategoryIndexRequest $request): View
    {
        $filters = $request->validated();

        return view('admin.categories.index', ['categories' => $this->categories->paginate($filters), 'filters' => $filters]);
    }

    public function create(): View
    {
        return view('admin.categories.create');
    }

    public function store(SaveCategoryRequest $request): RedirectResponse
    {
        $category = $this->categories->create($request->validated());

        return redirect()->route('admin.categories.edit', $category->id)->with('status', __('api.category.created', ['name' => $category->name_vi]));
    }

    public function edit(int $category): View
    {
        return view('admin.categories.edit', ['category' => Category::findOrFail($category)]);
    }

    public function update(SaveCategoryRequest $request, int $category): RedirectResponse
    {
        try {
            $updated = $this->categories->update($category, $request->validated());
        } catch (BusinessException $e) {
            // Cloudinary lỗi (503): chưa lưu gì, giữ chữ đã gõ để thử lại.
            return back()->withInput()->withErrors(['image' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return redirect()->route('admin.categories.edit', $updated->id)->with('status', __('api.category.updated', ['name' => $updated->name_vi]));
    }

    public function visibility(UpdateProductVisibilityRequest $request, int $category): RedirectResponse
    {
        $updated = $this->categories->setVisibility($category, $request->boolean('is_active'));

        return back()->with('status', __($updated->is_active ? 'api.category.shown' : 'api.category.hidden', ['name' => $updated->name_vi]));
    }

    public function destroy(int $category): RedirectResponse
    {
        try {
            $deleted = $this->categories->delete($category);
        } catch (BusinessException $e) {
            return back()->withErrors(['category' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return AdminList::redirect('admin.categories.index')->with('status', __('api.category.deleted', ['name' => $deleted->name_vi]));
    }

    public function restore(int $category): RedirectResponse
    {
        try {
            $restored = $this->categories->restore($category);
        } catch (BusinessException $e) {
            return back()->withErrors(['category' => $e->getMessage()])->with('error_code', $e->errorCode);
        }

        return back()->with('status', __('api.category.restored', ['name' => $restored->name_vi]));
    }
}
