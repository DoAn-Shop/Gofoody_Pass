<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\ProductIndexRequest;
use App\Http\Resources\ProductCardResource;
use App\Http\Resources\ProductDetailResource;
use App\Services\Catalog\CatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// GET /products, /products/{id}, công khai; có token khách thì thêm is_favorite.
class ProductController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function index(ProductIndexRequest $request): JsonResponse
    {
        $page = $this->catalog->paginateProducts($request->validated(), CatalogService::viewerFrom($request->user('sanctum')));

        return ApiResponse::paginated($page, ProductCardResource::collection($page->items()));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $product = $this->catalog->findProduct($id, CatalogService::viewerFrom($request->user('sanctum')));

        return ApiResponse::success(new ProductDetailResource($product));
    }
}
