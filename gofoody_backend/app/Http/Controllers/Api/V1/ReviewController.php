<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Review\ReportReviewRequest;
use App\Http\Requests\Api\V1\Review\StoreReviewRequest;
use App\Http\Requests\Api\V1\Review\UpdateReviewRequest;
use App\Models\Review;
use App\Services\Review\ReviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Đánh giá sản phẩm của khách. Chủ thể luôn là $request->user(), không nhận user_id từ app.
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    // Công khai; có token thì thêm is_mine để app ẩn nút Báo cáo trên đánh giá của chính mình.
    public function index(Request $request, int $id): JsonResponse
    {
        $page = $this->reviews->paginateForProduct($id);
        $viewerId = $request->user('sanctum')?->id;

        return ApiResponse::paginated($page, collect($page->items())->map(fn (Review $r) => [
            'id' => $r->id,
            'user_name' => $r->user?->name,
            'rating' => $r->rating,
            'comment' => $r->comment,
            'created_at' => $r->created_at->toIso8601String(),
            'edited' => $r->edited_at !== null,
            'is_mine' => $viewerId !== null && $r->user_id === $viewerId,
        ])->all());
    }

    public function store(StoreReviewRequest $request): JsonResponse
    {
        return ApiResponse::success($this->mine($this->reviews->create($request->user(), $request->validated())), __('api.review.created'), 201);
    }

    public function update(UpdateReviewRequest $request, int $id): JsonResponse
    {
        return ApiResponse::success($this->mine($this->reviews->update($request->user(), $id, $request->validated())), __('api.review.updated'));
    }

    public function report(ReportReviewRequest $request, int $id): JsonResponse
    {
        $this->reviews->report($request->user(), $id, $request->validated());

        return ApiResponse::success(null, __('api.review.reported'), 201);
    }

    private function mine(Review $r): array
    {
        return [
            'id' => $r->id,
            'order_item_id' => $r->order_item_id,
            'product_id' => $r->product_id,
            'rating' => $r->rating,
            'comment' => $r->comment,
            'edited' => $r->edited_at !== null,
        ];
    }
}
