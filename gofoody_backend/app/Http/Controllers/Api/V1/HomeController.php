<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductCardResource;
use App\Services\Catalog\CatalogService;
use App\Services\Catalog\RecommendationService;
use App\Services\Settings\SettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// GET /home, công khai; có token khách thì thêm is_favorite và for_you (gợi ý sản phẩm).
class HomeController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly SettingService $settings,
        private readonly RecommendationService $recommendations,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $viewer = CatalogService::viewerFrom($request->user('sanctum'));
        $categories = $this->catalog->categories();
        $sections = $this->catalog->homeSections($viewer);

        $data = [
            // Lọc banner theo danh mục đã tải, không thêm query
            'banners' => $this->settings->homeBanners($categories->modelKeys()),
            'categories' => CategoryResource::collection($categories),
            ...array_map(fn ($products) => ProductCardResource::collection($products), $sections),
        ];

        // Guest/Staff/Shipper (viewer null) không có key for_you, app ẩn mục.
        if ($viewer) {
            $data['for_you'] = ProductCardResource::collection($this->recommendations->forYou($viewer, $sections));
        }

        return ApiResponse::success($data);
    }
}
