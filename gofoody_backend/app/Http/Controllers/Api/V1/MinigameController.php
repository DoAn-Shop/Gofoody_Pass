<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MinigameAttemptStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Coupon\CouponIndexRequest;
use App\Http\Requests\Api\V1\Minigame\SubmitQuizRequest;
use App\Http\Resources\MinigameQuizAttemptResource;
use App\Http\Resources\MinigameRewardResource;
use App\Models\MinigameAttempt;
use App\Services\Minigame\IngredientQuizService;
use App\Services\Minigame\LuckySpinService;
use App\Services\Minigame\MinigameHubService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Trung tâm Minigame (chỉ khách). Client không bao giờ gửi kết quả/phần thưởng; mọi quyết định ở service.
class MinigameController extends Controller
{
    public function __construct(
        private readonly MinigameHubService $hub,
        private readonly LuckySpinService $spin,
        private readonly IngredientQuizService $quiz,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->hub->overview($request->user()));
    }

    // Gọi lại sau khi mất mạng trả đúng lượt đã quay (already_played = true), không phát thêm mã.
    public function spin(Request $request): JsonResponse
    {
        $r = $this->spin->spin($request->user());
        $attempt = $r['attempt'];

        return ApiResponse::success([
            'already_played' => $r['already_played'],
            'slot_key' => LuckySpinService::slotKey($attempt),
            'result' => MinigameHubService::attemptSummary($attempt),
            'coupon' => $attempt->status === MinigameAttemptStatus::Won && $attempt->coupon
                ? MinigameRewardResource::couponSummary($attempt->coupon) : null,
        ], status: $r['already_played'] ? 200 : 201);
    }

    public function startQuiz(Request $request): JsonResponse
    {
        return ApiResponse::success(new MinigameQuizAttemptResource($this->quiz->start($request->user())));
    }

    public function showQuiz(Request $request, int $id): JsonResponse
    {
        return ApiResponse::success(new MinigameQuizAttemptResource($this->quiz->find($request->user(), $id)));
    }

    public function submitQuiz(SubmitQuizRequest $request, int $id): JsonResponse
    {
        return ApiResponse::success(new MinigameQuizAttemptResource($this->quiz->submit($request->user(), $id, $request->answers())));
    }

    // Tái dùng CouponIndexRequest (chỉ nhận page). 20 mã/trang, mới nhất trước.
    public function rewards(CouponIndexRequest $request): JsonResponse
    {
        $page = MinigameAttempt::with(['game', 'coupon'])->where('user_id', $request->user()->id)
            ->where('status', MinigameAttemptStatus::Won->value)->whereNotNull('coupon_id')
            ->orderByDesc('id')->paginate(20, page: max(1, $request->integer('page', 1)));

        return ApiResponse::paginated($page, MinigameRewardResource::collection($page->items()));
    }
}
