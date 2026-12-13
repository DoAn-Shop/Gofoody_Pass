<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCardResource;
use App\Services\Catalog\FavoriteService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// /favorites, chỉ customer. POST: 201 khi mới thêm, 200 khi đã có; DELETE luôn 200.
class FavoriteController extends Controller
{
    public function __construct(private readonly FavoriteService $favorites) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->favorites->paginate($request->user());

        return ApiResponse::paginated($page, ProductCardResource::collection($page->items()));
    }

    public function store(Request $request, int $productId): JsonResponse
    {
        $created = $this->favorites->add($request->user(), $productId);

        return ApiResponse::success(['product_id' => $productId, 'is_favorite' => true], __('api.favorite.added'), $created ? 201 : 200);
    }

    public function destroy(Request $request, int $productId): JsonResponse
    {
        $this->favorites->remove($request->user(), $productId);

        return ApiResponse::success(['product_id' => $productId, 'is_favorite' => false], __('api.favorite.removed'));
    }
}
